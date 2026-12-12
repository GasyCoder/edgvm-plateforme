<?php

namespace App\Enums;

/**
 * État d'un e-mail de l'École.
 */
enum StatutDiffusion: string
{
    case Brouillon = 'brouillon';
    case Envoyee = 'envoyee';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Envoyee => 'Envoyé',
        };
    }
}
