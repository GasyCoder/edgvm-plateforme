<?php

namespace App\Actions;

use App\Models\Acte;
use App\Models\Doctorant;
use App\Models\PieceJointe;
use App\Support\PhotoDoctorant;
use Illuminate\Support\Facades\DB;

/**
 * Supprime le dossier d'un candidat jamais admis : ses présentations (et leur jury), ses pièces jointes et sa photo
 * (fichiers compris), ses notifications et son compte. Un doctorant (admis, inscrit) garde toujours son dossier.
 */
class SupprimerCandidat
{
    /**
     * Pourquoi ce dossier ne peut pas être supprimé, ou null s'il le peut.
     */
    public static function refus(Doctorant $doctorant): ?string
    {
        if (! $doctorant->estCandidat() || $doctorant->admis_le !== null) {
            return "{$doctorant->nomComplet()} n'est pas candidat : le dossier d'un doctorant ne se supprime pas.";
        }

        if ($doctorant->inscriptions()->exists() || Acte::query()->where('doctorant_id', $doctorant->id)->exists() || $doctorant->frais()->exists()) {
            return "{$doctorant->nomComplet()} a déjà une inscription, un acte ou un frais : le dossier ne se supprime pas.";
        }

        return null;
    }

    /**
     * À appeler après refus() === null.
     */
    public function __invoke(Doctorant $doctorant): void
    {
        DB::transaction(function () use ($doctorant): void {
            $doctorant->passages()->each(fn ($passage) => $passage->delete());
            $doctorant->piecesJointes()->each(fn (PieceJointe $piece) => $piece->delete());
            PhotoDoctorant::supprimer($doctorant);

            $user = $doctorant->user()->first();
            $doctorant->delete();

            if ($user !== null) {
                $user->notifications()->delete();
                $user->delete();
            }
        });
    }
}
