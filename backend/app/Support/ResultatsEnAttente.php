<?php

namespace App\Support;

/**
 * Un résultat d'évaluation n'existe pour le doctorant qu'une fois notifié par l'École. « Admis : Oui » crée aussitôt son inscription
 * au niveau supérieur et ses frais : tant que le masquage est actif, ces lignes sont absentes de toutes les lectures
 * (`Inscription` et `FraisDoctorant`), quel que soit l'écran. Actif pour les requêtes d'un doctorant et du site public.
 */
final class ResultatsEnAttente
{
    private static bool $masques = false;

    public static function masques(): bool
    {
        return self::$masques;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $lecture
     * @return T
     */
    public static function masquer(callable $lecture, bool $masquer = true): mixed
    {
        $avant = self::$masques;
        self::$masques = $masquer;

        try {
            return $lecture();
        } finally {
            self::$masques = $avant;
        }
    }
}
