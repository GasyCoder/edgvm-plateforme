<?php

namespace App\Enums;

/**
 * À qui s'adresse un e-mail de l'École.
 */
enum CibleDiffusion: string
{
    case Doctorants = 'doctorants';
    case Membres = 'membres';
    case Tous = 'tous';
    case Personnes = 'personnes';

    public function libelle(): string
    {
        return match ($this) {
            self::Doctorants => 'Doctorants',
            self::Membres => 'Membres d\'équipe',
            self::Tous => 'Doctorants et membres d\'équipe',
            self::Personnes => 'Personnes choisies',
        };
    }
}
