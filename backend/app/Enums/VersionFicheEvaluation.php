<?php

namespace App\Enums;

/**
 * Deux versions de la fiche d'évaluation de l'École : projet de thèse (D1) et document de thèse (D2 et suivants).
 */
enum VersionFicheEvaluation: string
{
    case ProjetThese = 'projet_these';
    case These = 'these';

    public function libelle(): string
    {
        return match ($this) {
            self::ProjetThese => 'Projet de thèse (D1)',
            self::These => 'Document de thèse (D2 et suivants)',
        };
    }

    /**
     * Intitulés imprimés sur la fiche et repris dans le formulaire de saisie.
     *
     * @return array{tableau_rapport: string, critere_rapport: string, tableau_document: string, regle_validation: string}
     */
    public function libelles(): array
    {
        return match ($this) {
            self::ProjetThese => [
                'tableau_rapport' => 'Évaluation du document de projet de thèse',
                'critere_rapport' => "Conformité du projet ou du rapport d'avancement",
                'tableau_document' => 'Évaluation relative à la formation doctorale 90 crédits',
                'regle_validation' => "La validation permet au doctorant de s'inscrire en 2ème année de thèse",
            ],
            self::These => [
                'tableau_rapport' => 'Évaluation du document de thèse',
                'critere_rapport' => "Conformité et publications du rapport d'avancement",
                'tableau_document' => 'Évaluation du document de la thèse',
                'regle_validation' => "La validation permet au doctorant de s'inscrire en année suivante de thèse",
            ],
        };
    }
}
