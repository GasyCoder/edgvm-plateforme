<?php

namespace App\Enums;

/**
 * Deux versions de la fiche d'évaluation de l'état d'avancement : D1 (avec la formation doctorale de 90 crédits) et D2 et suivants.
 * La valeur `projet_these` est gardée en base ; un D1 présente déjà l'état d'avancement de sa thèse, jamais un projet.
 */
enum VersionFicheEvaluation: string
{
    case ProjetThese = 'projet_these';
    case These = 'these';

    public function libelle(): string
    {
        return match ($this) {
            self::ProjetThese => "État d'avancement (D1)",
            self::These => "État d'avancement (D2 et suivants)",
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
                'tableau_rapport' => "Évaluation du rapport de l'état d'avancement",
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
