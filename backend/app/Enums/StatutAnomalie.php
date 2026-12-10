<?php

namespace App\Enums;

enum StatutAnomalie: string
{
    case ATraiter = 'a_traiter';
    case Ignoree = 'ignoree';
    case Reparee = 'reparee';

    public function libelle(): string
    {
        return match ($this) {
            self::ATraiter => 'À traiter',
            self::Ignoree => 'Ignorée',
            self::Reparee => 'Réparée',
        };
    }
}
