<?php

namespace App\Actions;

use App\Models\Acte;
use App\Models\Doctorant;

/**
 * Supprime le dossier d'un candidat jamais admis : ses présentations (et leur jury), ses pièces jointes et sa photo
 * (fichiers compris), ses notifications et son compte. Un doctorant (admis, inscrit) se supprime depuis la page Doctorants.
 */
class SupprimerCandidat
{
    public function __construct(private readonly SupprimerDoctorant $supprimer) {}

    /**
     * Pourquoi ce dossier ne peut pas être supprimé, ou null s'il le peut.
     */
    public static function refus(Doctorant $doctorant): ?string
    {
        if (! $doctorant->estCandidat() || $doctorant->admis_le !== null) {
            return "{$doctorant->nomComplet()} n'est pas candidat : supprimez son dossier depuis la page Doctorants.";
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
        ($this->supprimer)($doctorant);
    }
}
