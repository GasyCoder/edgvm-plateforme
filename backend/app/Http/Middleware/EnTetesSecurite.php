<?php

namespace App\Http\Middleware;

use App\Support\PolitiqueContenu;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Complète les en-têtes posés par public/.htaccess : politique de contenu selon le type de réponse,
 * et réponses de l'API jamais gardées par le navigateur ni par un intermédiaire.
 */
class EnTetesSecurite
{
    private const CSP = 'Content-Security-Policy';

    /** Réponses de l'API sans donnée personnelle, qui peuvent être gardées */
    private const PUBLIQUES = ['application', 'public.*'];

    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);

        if ($request->is('api/*') && ! $request->routeIs(...self::PUBLIQUES)) {
            $reponse->headers->set('Cache-Control', 'no-store, private');
        }

        if (! $reponse->headers->has(self::CSP)) {
            $reponse->headers->set(self::CSP, $this->politique($reponse));
        }

        return $reponse;
    }

    private function politique(Response $reponse): string
    {
        if ($reponse instanceof JsonResponse) {
            return PolitiqueContenu::DONNEES;
        }

        /* La page d'erreur détaillée de Laravel (développement seulement) a besoin de ses scripts */
        $page = str_starts_with((string) $reponse->headers->get('Content-Type'), 'text/html');

        return $page && ! config('app.debug') ? PolitiqueContenu::PAGE : PolitiqueContenu::DOCUMENT;
    }
}
