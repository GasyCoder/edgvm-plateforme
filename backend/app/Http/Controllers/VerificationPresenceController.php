<?php

namespace App\Http\Controllers;

use App\Support\FichePresence;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Page publique de vérification d'une fiche de présence (QR code) : son titre, sa date et son lieu.
 */
class VerificationPresenceController extends Controller
{
    public function __invoke(Request $request, string $code): Response
    {
        $fiche = FichePresence::verifier($code, $request->query('t'), $request->query('d'), $request->query('l'), $request->query('m'));

        return response()->view('verification.presence', ['fiche' => $fiche], $fiche ? 200 : 404);
    }
}
