<?php

namespace App\Http\Controllers;

use App\Support\FormulaireComite;
use Illuminate\Http\Response;

/**
 * Page publique de vérification d'un formulaire du comité de suivi (QR code imprimé) : le document, le nom et le numéro déjà lisibles
 * dessus. Jamais le rendez-vous (le troisième dirait une demande de prolongation) ni l'avis, que la plateforme ne connaît pas.
 */
class VerificationFormulaireComiteController extends Controller
{
    public function __invoke(string $code): Response
    {
        $formulaire = FormulaireComite::verifier($code);

        return response()->view('verification.comite', ['formulaire' => $formulaire], $formulaire ? 200 : 404);
    }
}
