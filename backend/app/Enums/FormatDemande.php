<?php

namespace App\Enums;

/** Version demandée d'un document : électronique (acte avec QR code) ou original papier tamponné. */
enum FormatDemande: string
{
    case Pdf = 'pdf';
    case Papier = 'papier';

    public function libelle(): string
    {
        return match ($this) {
            self::Pdf => 'Version électronique (PDF)',
            self::Papier => 'Original papier avec cachet',
        };
    }
}
