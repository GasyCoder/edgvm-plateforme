<?php

namespace App\Http\Controllers;

use App\Support\PolitiqueContenu;
use App\Support\ReglagesApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Sert l'interface Nuxt (construite en fichiers statiques dans public/) pour toutes les adresses
 * qui ne sont ni l'API ni un fichier : c'est elle qui affiche la bonne page.
 */
class InterfaceController extends Controller
{
    public const FICHIER = 'app.html';

    public function __invoke(Request $request): Response|JsonResponse
    {
        if ($request->is('api/*', 'sanctum/*', 'telechargements/*', 'verifier/*', 'marque/*')) {
            return response()->json(['message' => 'Adresse introuvable.'], 404);
        }

        // Fichier d'une ancienne version : une vraie erreur, que l'interface sait traiter (et non la page, qui bloquerait l'affichage).
        if ($request->is('_nuxt/*')) {
            return response()->json(['message' => 'Fichier introuvable.'], 404);
        }

        $chemin = public_path(self::FICHIER);

        if (! is_file($chemin)) {
            return response("L'interface n'est pas encore installée.", 503);
        }

        $html = (string) file_get_contents($chemin);

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache, private',
            ...PolitiqueContenu::enTetesInterface($html),
            'Cross-Origin-Opener-Policy' => 'same-origin-allow-popups',
            ...(ReglagesApplication::indexationAutorisee() ? [] : ['X-Robots-Tag' => 'noindex, nofollow']),
        ]);
    }
}
