<?php

namespace App\Enums;

/**
 * Code de redoublement de la liste du Ministère, propre à chaque inscription annuelle.
 */
enum CodeRedoublement: string
{
    case Nouveau = 'nouveau';
    case Redoublant = 'redoublant';
    case Triplant = 'triplant';

    public function libelle(): string
    {
        return match ($this) {
            self::Nouveau => 'N (Nouveau)',
            self::Redoublant => 'R (Redoublant)',
            self::Triplant => 'T+ (Triplant ou plus)',
        };
    }
}
