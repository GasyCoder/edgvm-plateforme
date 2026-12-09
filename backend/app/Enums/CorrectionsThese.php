<?php

namespace App\Enums;

/**
 * Corrections du livre de thèse demandées par la commission de lecture, avant la soutenance.
 */
enum CorrectionsThese: string
{
    case Aucune = 'aucune';
    case Mineures = 'mineures';
    case Majeures = 'majeures';

    public function libelle(): string
    {
        return match ($this) {
            self::Aucune => 'Aucune correction',
            self::Mineures => 'Corrections mineures',
            self::Majeures => 'Corrections majeures',
        };
    }
}
