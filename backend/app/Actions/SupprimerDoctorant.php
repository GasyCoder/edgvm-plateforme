<?php

namespace App\Actions;

use App\Enums\StatutDeclaration;
use App\Models\Acte;
use App\Models\DeclarationVersement;
use App\Models\Doctorant;
use App\Models\PieceJointe;
use App\Support\JournalSecurite;
use App\Support\PhotoDoctorant;
use App\Support\SessionsCompte;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Supprime tout le dossier d'une personne : inscriptions, frais, passages (et leurs modérateurs), pièces jointes et photo
 * (fichiers compris), demandes, reçus refusés ou annulés, notifications et compte. Un dossier qui porte une trace officielle
 * (paiement, acte, PV, reçu à vérifier, soutenance évaluée) se garde : on change son statut.
 */
class SupprimerDoctorant
{
    /**
     * Pourquoi ce dossier ne peut pas être supprimé, ou null s'il le peut.
     */
    public static function refus(Doctorant $doctorant): ?string
    {
        $traces = array_keys(array_filter([
            'un paiement enregistré' => $doctorant->paiements()->exists(),
            'un acte délivré' => Acte::query()->where('doctorant_id', $doctorant->id)->exists(),
            "un PV d'évaluation" => $doctorant->procesVerbaux()->exists(),
            'un reçu à vérifier' => $doctorant->declarationsVersements()->where('statut', StatutDeclaration::EnAttente->value)->exists(),
            'une soutenance évaluée' => $doctorant->passages()->whereNotNull('mention')->exists(),
        ]));

        return $traces === [] ? null
            : "Le dossier de {$doctorant->nomComplet()} ne peut pas être supprimé, il contient : ".implode(', ', $traces).'. Passez plutôt son statut à « Abandon » ou « Suspendu ».';
    }

    /**
     * À appeler après refus() === null.
     */
    public function __invoke(Doctorant $doctorant): void
    {
        DB::transaction(function () use ($doctorant): void {
            $user = $doctorant->user()->first();

            $doctorant->frais()->delete();
            $doctorant->inscriptions()->delete();
            $doctorant->passages()->get()->each->delete();
            $doctorant->declarationsVersements()->get()->each(fn (DeclarationVersement $declaration) => $declaration->delete());
            $doctorant->piecesJointes()->get()->each(fn (PieceJointe $piece) => $piece->delete());
            PhotoDoctorant::supprimer($doctorant);
            $doctorant->delete();

            if ($user !== null) {
                SessionsCompte::fermer($user);
                $user->notifications()->delete();
                $user->delete();
            }
        });

        JournalSecurite::noter('doctorant.supprime', ['doctorant' => $doctorant->id, 'matricule' => $doctorant->matricule]);
    }

    /**
     * Supprime les dossiers qui peuvent l'être.
     *
     * @param  Collection<int, Doctorant>  $doctorants
     * @return array{supprimes: int, gardes: array<int, string>}
     */
    public function plusieurs(Collection $doctorants): array
    {
        [$libres, $gardes] = $doctorants->partition(fn (Doctorant $doctorant): bool => self::refus($doctorant) === null);
        $libres->each(fn (Doctorant $doctorant) => $this($doctorant));

        return ['supprimes' => $libres->count(), 'gardes' => $gardes->map(fn (Doctorant $doctorant): string => $doctorant->nomComplet())->values()->all()];
    }
}
