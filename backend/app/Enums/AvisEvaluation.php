<?php

namespace App\Enums;

/**
 * Les trois cases de la fiche d'évaluation : Validé, Non validé, Validé sous réserve.
 */
enum AvisEvaluation: string
{
    case Valide = 'valide';
    case NonValide = 'non_valide';
    case ValideSousReserve = 'valide_sous_reserve';

    public function libelle(): string
    {
        return match ($this) {
            self::Valide => 'Validé',
            self::NonValide => 'Non validé',
            self::ValideSousReserve => 'Validé sous réserve',
        };
    }
}
