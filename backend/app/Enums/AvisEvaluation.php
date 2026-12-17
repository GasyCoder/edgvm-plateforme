<?php

namespace App\Enums;

/**
 * Les cases de la fiche d'évaluation : Validé, Non validé, Ajourné(e), Validé sous réserve.
 * « Ajourné(e) » (demandé par l'utilisateur) ne sert qu'au PV d'un doctorant, jamais au projet d'un candidat.
 */
enum AvisEvaluation: string
{
    case Valide = 'valide';
    case NonValide = 'non_valide';
    case Ajourne = 'ajourne';
    case ValideSousReserve = 'valide_sous_reserve';

    public function libelle(): string
    {
        return match ($this) {
            self::Valide => 'Validé',
            self::NonValide => 'Non validé',
            self::Ajourne => 'Ajourné(e)',
            self::ValideSousReserve => 'Validé sous réserve',
        };
    }
}
