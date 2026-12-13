<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Changement d'adresse de la plateforme : les pages demandées à une ancienne adresse (ANCIENNES_ADRESSES) renvoient vers
 * la même page à la nouvelle (APP_URL) : liens des e-mails, favoris, QR codes imprimés.
 *
 * Restent servis sur place : l'application Android, dont l'adresse est fixée dans l'APK (une redirection ouvrirait le
 * navigateur) ; l'API et les téléchargements, pour une page encore ouverte et pour le site vitrine.
 * Redirection provisoire (302) et jamais gardée : revenir en arrière reste possible.
 */
class AncienneAdresse
{
    private const APPLICATION_MOBILE = 'EDGVM-App';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() || $request->is('api/*', 'sanctum/*', 'telechargements/*', 'up') || self::nouvelle($request) === null) {
            return $next($request);
        }

        return redirect()->away(self::nouvelle($request).$request->getRequestUri(), 302, ['Cache-Control' => 'no-store, private']);
    }

    /**
     * Nouvelle adresse à donner à ce visiteur, null s'il est déjà au bon endroit.
     */
    public static function nouvelle(Request $request): ?string
    {
        $concerne = in_array($request->getHost(), (array) config('app.anciennes_adresses'), true)
            && ! str_contains((string) $request->userAgent(), self::APPLICATION_MOBILE);

        return $concerne ? rtrim((string) config('app.url'), '/') : null;
    }
}
