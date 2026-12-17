<?php

namespace App\Http\Middleware;

use App\Enums\ResultatTurnstile;
use App\Support\JournalSecurite;
use App\Support\Turnstile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Formulaire public protégé contre les robots : « VerifierTurnstile::class.':connexion' ».
 * Le paramètre est le nom du formulaire, que l'interface donne aussi à Turnstile.
 * « apres-echecs » (connexion) : demandé seulement après plusieurs échecs (Turnstile::exigePourConnexion).
 */
class VerifierTurnstile
{
    public function handle(Request $request, Closure $next, string $formulaire, ?string $mode = null): Response
    {
        if (! Turnstile::actif() || ($mode === 'apres-echecs' && ! Turnstile::exigePourConnexion($request))) {
            return $next($request);
        }

        $resultat = Turnstile::verifier($request->input(Turnstile::CHAMP), $formulaire);

        if ($resultat === ResultatTurnstile::Valide || ($resultat === ResultatTurnstile::Indisponible && Turnstile::accepteSiIndisponible())) {
            return $next($request);
        }

        JournalSecurite::noter('turnstile_refuse', ['formulaire' => $formulaire, 'raison' => $resultat->value]);

        return response()->json([
            'message' => $resultat->message(),
            'errors' => [Turnstile::CHAMP => [$resultat->message()]],
            'turnstile' => $resultat->value,
        ], $resultat === ResultatTurnstile::Indisponible ? 503 : 422);
    }
}
