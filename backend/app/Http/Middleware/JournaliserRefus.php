<?php

namespace App\Http\Middleware;

use App\Support\JournalSecurite;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Note les accès refusés (403), les limites de débit atteintes (429) et les formulaires expirés (419).
 */
class JournaliserRefus
{
    private const EVENEMENTS = [403 => 'acces_refuse', 419 => 'jeton_csrf_refuse', 429 => 'limite_atteinte'];

    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        if ($evenement = self::EVENEMENTS[$reponse->getStatusCode()] ?? null) {
            JournalSecurite::noter($evenement, ['methode' => $request->method()], 'warning');
        }

        return $reponse;
    }
}
