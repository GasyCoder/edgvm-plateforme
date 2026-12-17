<?php

namespace App\Http\Controllers;

use App\Support\LettresAdmission;
use Illuminate\Http\Response;

/**
 * Page publique de vérification d'une lettre d'admission exportée avant l'admission (QR code) : à qui et de quand elle est,
 * et si le jury admet toujours le candidat. La lettre ne fait foi que signée par le directeur.
 */
class VerificationLettreAdmissionController extends Controller
{
    public function __invoke(string $code): Response
    {
        $lettre = LettresAdmission::verifier($code);

        return response()->view('verification.lettre-admission', ['lettre' => $lettre], $lettre ? 200 : 404);
    }
}
