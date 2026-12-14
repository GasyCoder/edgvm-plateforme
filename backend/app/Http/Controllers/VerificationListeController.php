<?php

namespace App\Http\Controllers;

use App\Support\ListeDoctorants;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Page publique de vérification d'une liste imprimée (QR code) : son titre, sa date et son nombre de personnes, jamais les noms.
 */
class VerificationListeController extends Controller
{
    public function __invoke(Request $request, string $code): Response
    {
        $liste = ListeDoctorants::verifier($code, $request->query('t'));

        return response()->view('verification.liste', ['liste' => $liste], $liste ? 200 : 404);
    }
}
