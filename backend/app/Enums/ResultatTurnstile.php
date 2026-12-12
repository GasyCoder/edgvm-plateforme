<?php

namespace App\Enums;

/**
 * Résultat de la vérification anti-robot (Cloudflare Turnstile).
 */
enum ResultatTurnstile: string
{
    case Valide = 'valide';
    case Absent = 'absent';
    case Invalide = 'invalide';
    case Expire = 'expire';
    case Indisponible = 'indisponible';

    public function message(): string
    {
        return match ($this) {
            self::Valide => '',
            self::Absent => 'La vérification anti-robot n\'est pas terminée. Patientez quelques secondes, puis réessayez.',
            self::Invalide => 'La vérification anti-robot a échoué. Réessayez.',
            self::Expire => 'La vérification anti-robot a expiré. Réessayez.',
            self::Indisponible => 'La vérification anti-robot est indisponible pour le moment. Réessayez dans quelques minutes.',
        };
    }
}
