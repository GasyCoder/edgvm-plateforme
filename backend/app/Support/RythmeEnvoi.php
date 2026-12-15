<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Rythme commun des e-mails envoyés en nombre (messages de l'École, convocations et programmes, modérateurs,
 * annonces de soutenance) : un toutes les 3 secondes pour toute la plateforme. Plusieurs envois lancés ensemble
 * se mettent à la suite au lieu de partir en même temps : une rafale fait suspendre le compte d'envoi par la messagerie.
 */
class RythmeEnvoi
{
    public const INTERVALLE_SECONDES = 3;

    private const CLE = 'rythme-envoi:prochain';

    /**
     * Délai en secondes avant le prochain e-mail, et réserve sa place dans le rythme.
     */
    public static function prochain(): int
    {
        return Cache::lock('rythme-envoi', 10)->block(10, function (): int {
            $maintenant = now()->getTimestamp();
            $libre = max($maintenant, (int) Cache::get(self::CLE, 0));
            Cache::put(self::CLE, $libre + self::INTERVALLE_SECONDES, now()->addDay());

            return $libre - $maintenant;
        });
    }

    /**
     * Le refus vient du compte d'envoi de l'École (envoi suspendu, connexion refusée), pas de l'adresse du destinataire.
     */
    public static function messagerieIndisponible(?Throwable $exception): bool
    {
        $message = (string) $exception?->getMessage();

        return $exception?->getCode() === 535 || str_contains($message, '535') || stripos($message, 'has been suspended') !== false
            || stripos($message, 'Failed to authenticate') !== false || stripos($message, 'Connection could not be established') !== false;
    }
}
