<?php

namespace App\Actions;

use App\Enums\FonctionMembre;
use App\Models\Doctorant;
use App\Models\MembreEquipe;
use App\Support\DirecteurThese;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Personnalités extérieures du comité de suivi d'un doctorant. Elles viennent du répertoire des membres d'équipe, ou y entrent :
 * une personne déjà connue (même e-mail, sinon même nom) est reprise, jamais créée deux fois. Tout est refusé au premier problème.
 */
class EnregistrerComiteSuivi
{
    private const COORDONNEES = ['titre', 'etablissement', 'adresse', 'email', 'telephone'];

    /**
     * @param  list<array{id?: ?int, nom?: ?string, titre?: ?string, etablissement?: ?string, adresse?: ?string, email?: ?string, telephone?: ?string}>  $personnalites
     */
    public function __invoke(Doctorant $doctorant, array $personnalites): void
    {
        DB::transaction(function () use ($doctorant, $personnalites): void {
            $comite = [];

            foreach ($personnalites as $i => $saisie) {
                $membre = empty($saisie['id']) ? $this->reprendreOuCreer($saisie) : $this->completer(MembreEquipe::query()->findOrFail($saisie['id']), $saisie, $i);

                if (isset($comite[$membre->id])) {
                    $this->refuser($i, 'nom', $membre->nomAvecTitre().' est déjà la première personnalité.');
                }
                if ($this->encadre($membre, $doctorant)) {
                    $this->refuser($i, 'nom', $membre->nomAvecTitre().' encadre cette thèse : choisissez une personne qui n\'y participe pas.');
                }
                $comite[$membre->id] = ['ordre' => $i + 1];
            }

            $doctorant->comiteSuivi()->sync($comite);
        });
    }

    /**
     * Personne choisie dans le répertoire : ses coordonnées envoyées remplacent celles de sa fiche.
     *
     * @param  array<string, mixed>  $saisie
     */
    private function completer(MembreEquipe $membre, array $saisie, int $i): MembreEquipe
    {
        $email = $saisie['email'] ?? null;
        $autre = $email === null ? null : MembreEquipe::query()->whereKeyNot($membre->id)->whereRaw('lower(email) = ?', [$email])->first();
        if ($autre !== null) {
            $this->refuser($i, 'email', 'Cette adresse est déjà celle de '.$autre->nomAvecTitre().'.');
        }
        $membre->update(array_intersect_key($saisie, array_flip(self::COORDONNEES)));

        return $membre;
    }

    /**
     * Nom écrit à la main : la personne qui a cette adresse ou, à défaut, ce nom sans autre adresse ; seuls les blancs de sa fiche
     * sont remplis. Sinon une personne sans équipe est ajoutée au répertoire.
     *
     * @param  array<string, mixed>  $saisie
     */
    private function reprendreOuCreer(array $saisie): MembreEquipe
    {
        $email = $saisie['email'] ?? null;
        $cle = DirecteurThese::cle((string) $saisie['nom']);
        $connu = ($email === null ? null : MembreEquipe::query()->whereRaw('lower(email) = ?', [$email])->first())
            ?? MembreEquipe::query()->orderBy('id')->get()
                ->first(fn (MembreEquipe $membre): bool => $cle !== '' && DirecteurThese::cle($membre->nom) === $cle && ($email === null || blank($membre->email)));
        $coordonnees = array_filter(array_intersect_key($saisie, array_flip(self::COORDONNEES)), filled(...));

        if ($connu === null) {
            return MembreEquipe::query()->create(['nom' => $saisie['nom'], 'fonction' => FonctionMembre::Membre, ...$coordonnees]);
        }
        $connu->update(array_filter($coordonnees, fn (string $champ): bool => blank($connu->{$champ}), ARRAY_FILTER_USE_KEY));

        return $connu;
    }

    /** Les deux personnalités ne participent pas au travail de thèse (texte du formulaire de l'École). */
    private function encadre(MembreEquipe $membre, Doctorant $doctorant): bool
    {
        return collect([$doctorant->directeur_these, $doctorant->co_directeur, $doctorant->co_encadrant])
            ->contains(fn (?string $nom): bool => DirecteurThese::trouver($nom, collect([$membre])) !== null);
    }

    private function refuser(int $i, string $champ, string $message): never
    {
        throw ValidationException::withMessages(["personnalites.{$i}.{$champ}" => $message]);
    }
}
