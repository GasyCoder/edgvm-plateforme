<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\FichePresenceRequest;
use Illuminate\Http\Response;

/**
 * Fiche de présence vierge en PDF, dessinée à la demande.
 */
class FichePresenceController extends Controller
{
    public function __invoke(FichePresenceRequest $request): Response
    {
        $fiche = $request->fiche();

        return response($fiche->pdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$fiche->nomFichier().'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
