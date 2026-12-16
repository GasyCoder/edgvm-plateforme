<?php

namespace App\Http\Controllers;

use App\Support\FichesResultat;
use Illuminate\Http\Response;

/**
 * Page publique de vérification d'une fiche d'évaluation exportée (QR code) : à qui et de quand elle est, et si le résultat
 * a changé depuis. Jamais le résultat : le document, modifiable dans Word, ne fait pas foi sans signature.
 */
class VerificationFicheResultatController extends Controller
{
    public function __invoke(string $code): Response
    {
        $fiche = FichesResultat::verifier($code);

        return response()->view('verification.fiche-resultat', ['fiche' => $fiche], $fiche ? 200 : 404);
    }
}
