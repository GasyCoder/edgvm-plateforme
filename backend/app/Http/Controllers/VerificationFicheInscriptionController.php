<?php

namespace App\Http\Controllers;

use App\Support\FicheInscription;
use Illuminate\Http\Response;

/**
 * Page publique de vérification d'une fiche d'inscription (QR code imprimé) : le nom, le numéro et l'année déjà lisibles sur la fiche,
 * et si l'inscription est validée. Jamais les coordonnées, le paiement ni une dérogation.
 */
class VerificationFicheInscriptionController extends Controller
{
    public function __invoke(string $code): Response
    {
        $fiche = FicheInscription::verifier($code);

        return response()->view('verification.inscription', ['fiche' => $fiche], $fiche ? 200 : 404);
    }
}
