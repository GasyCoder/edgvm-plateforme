<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réponses de l'API compressées : 40 Ko deviennent 5 Ko, soit un ou deux allers-retours de moins sur une liaison lointaine.
 * Le serveur frontal d'o2switch ne compresse pas le JSON et ne transmet pas Accept-Encoding : l'interface l'annonce
 * par l'en-tête X-Compression (useApi, page d'entrée).
 */
class CompresserReponse
{
    /** En dessous, la réponse tient déjà dans un paquet */
    private const TAILLE_MINIMALE = 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        if (! $reponse instanceof JsonResponse || ! $this->acceptee($request) || $reponse->headers->has('Content-Encoding')) {
            return $reponse;
        }

        $contenu = (string) $reponse->getContent();
        if (strlen($contenu) >= self::TAILLE_MINIMALE && ($compresse = gzencode($contenu, 6)) !== false) {
            $reponse->setContent($compresse);
            $reponse->headers->set('Content-Encoding', 'gzip');
            $reponse->headers->remove('Content-Length');
            $reponse->setVary(['Accept-Encoding', 'X-Compression'], false);
        }

        return $reponse;
    }

    private function acceptee(Request $request): bool
    {
        return $request->header('X-Compression') === 'gzip' || in_array('gzip', $request->getEncodings(), true);
    }
}
