<?php

namespace App\Support;

/**
 * Politique de sécurité du contenu (en-tête CSP) : ce que le navigateur a le droit de charger et d'exécuter.
 */
class PolitiqueContenu
{
    private const CLOUDFLARE = 'https://challenges.cloudflare.com';

    /** Réponses de l'API : des données, jamais une page */
    public const DONNEES = "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'";

    /** Documents (PDF, images) ouverts dans un onglet ou dans un aperçu de la plateforme */
    public const DOCUMENT = "frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'";

    /** Pages écrites par Laravel (vérification d'un acte, erreurs) : aucun script */
    public const PAGE = "default-src 'self'; script-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; ".self::DOCUMENT;

    /**
     * Appliquée par défaut ; « observer » (CSP_MODE) la signale seulement dans la console du navigateur.
     *
     * @return array<string, string>
     */
    public static function enTetesInterface(string $html): array
    {
        return config('securite.csp') === 'observer'
            ? ['Content-Security-Policy' => self::DOCUMENT, 'Content-Security-Policy-Report-Only' => self::interface($html)]
            : ['Content-Security-Policy' => self::interface($html)];
    }

    /**
     * Interface Nuxt : ses propres fichiers, et les scripts écrits dans la page reconnus par leur empreinte (calculée
     * sur la page servie, donc toujours juste après une construction). Les styles en ligne sont nécessaires à Vue.
     * Cloudflare Turnstile est toujours autorisé, même sans clés : l'appareil garde la page avec ses en-têtes, et une
     * politique plus ancienne bloquerait la connexion le jour où la protection est activée.
     */
    public static function interface(string $html): string
    {
        return implode('; ', [
            "default-src 'self'",
            trim("script-src 'self' ".implode(' ', self::empreintes($html))).' '.self::CLOUDFLARE,
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "frame-src 'self' blob: ".self::CLOUDFLARE,
            "worker-src 'self'",
            "manifest-src 'self'",
            self::DOCUMENT,
        ]);
    }

    /**
     * @return array<int, string>
     */
    private static function empreintes(string $html): array
    {
        preg_match_all('#<script\b([^>]*)>(.*?)</script>#si', $html, $scripts, PREG_SET_ORDER);

        return collect($scripts)
            ->reject(fn (array $script) => preg_match('#\bsrc\s*=|application/(ld\+)?json#i', $script[1]) === 1)
            ->map(fn (array $script) => "'sha256-".base64_encode(hash('sha256', $script[2], true))."'")
            ->unique()->values()->all();
    }
}
