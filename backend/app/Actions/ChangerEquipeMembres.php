<?php

namespace App\Actions;

use App\Enums\FonctionMembre;
use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use App\Models\User;
use App\Support\JournalSecurite;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Place des personnes du répertoire dans une autre équipe d'accueil, ou hors de toute équipe.
 * Les séances, jurys et commissions déjà prévus ne changent pas. Les accès d'un compte non plus : ils se règlent
 * dans « Utilisateurs », l'administration en est avertie.
 */
class ChangerEquipeMembres
{
    /**
     * @param  Collection<int, MembreEquipe>  $membres
     * @return array{deplaces: int, deja: int, avertissements: array<int, string>}
     */
    public function __invoke(Collection $membres, ?EquipeAccueil $equipe): array
    {
        $membres->loadMissing('equipeAccueil');
        $deplaces = $membres->filter(fn (MembreEquipe $membre): bool => $membre->equipe_accueil_id !== $equipe?->id)->values();
        $avertissements = [...$this->responsables($deplaces), ...$this->comptes($deplaces, $equipe)];

        DB::transaction(fn () => $deplaces->each(fn (MembreEquipe $membre) => $membre->changerEquipe($equipe?->id)->save()));
        JournalSecurite::noter('membres_equipe.deplaces', ['membres' => $deplaces->modelKeys(), 'equipe' => $equipe?->id]);

        return ['deplaces' => $deplaces->count(), 'deja' => $membres->count() - $deplaces->count(), 'avertissements' => $avertissements];
    }

    /**
     * @param  Collection<int, MembreEquipe>  $deplaces
     * @return array<int, string>
     */
    private function responsables(Collection $deplaces): array
    {
        return $deplaces->filter(fn (MembreEquipe $membre): bool => $membre->fonction === FonctionMembre::Responsable && $membre->equipeAccueil !== null)
            ->map(fn (MembreEquipe $membre): string => $membre->nomAvecTitre().' n\'est plus responsable : choisissez un nouveau responsable pour '.$membre->equipeAccueil->sigle.'.')
            ->values()->all();
    }

    /**
     * Comptes (même e-mail) qui gardent l'accès aux doctorants de l'ancienne équipe.
     *
     * @param  Collection<int, MembreEquipe>  $deplaces
     * @return array<int, string>
     */
    private function comptes(Collection $deplaces, ?EquipeAccueil $equipe): array
    {
        $adresses = $deplaces->map(fn (MembreEquipe $membre): string => mb_strtolower(trim((string) $membre->email)))->filter()->values();
        $comptes = User::query()->with('equipesAccueil')->whereIn('email', $adresses)->get()
            ->filter(fn (User $compte): bool => $compte->estMembreEad())
            ->keyBy(fn (User $compte): string => mb_strtolower($compte->email));

        return $deplaces->map(function (MembreEquipe $membre) use ($comptes, $equipe): ?string {
            $restantes = $comptes->get(mb_strtolower(trim((string) $membre->email)))?->equipesAccueil->where('id', '!=', $equipe?->id);

            return $restantes?->isNotEmpty()
                ? 'Le compte de '.$membre->nomAvecTitre().' voit encore les doctorants d\''.$restantes->pluck('sigle')->implode(', ').' : changez ses équipes dans « Utilisateurs ».'
                : null;
        })->filter()->values()->all();
    }
}
