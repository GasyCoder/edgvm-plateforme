<?php

namespace App\Http\Middleware;

use App\Support\ResultatsEnAttente;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Doctorant connecté, ou site public (aucun compte) : rien ne laisse deviner un résultat pas encore notifié.
 */
class MasquerResultatsEnAttente
{
    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = $request->user();

        return ResultatsEnAttente::masquer(fn (): Response => $next($request), $utilisateur === null || $utilisateur->estDoctorant());
    }
}
