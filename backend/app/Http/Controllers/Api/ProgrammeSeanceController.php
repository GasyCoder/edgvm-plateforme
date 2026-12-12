<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Seance;
use App\Support\FichierExcel;
use App\Support\ProgrammeSeance;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fiche de programme d'une séance, en PDF ou en Excel.
 */
class ProgrammeSeanceController extends Controller
{
    public function __invoke(Request $request, Seance $seance, string $format): Response|StreamedResponse
    {
        $this->authorize('programme', $seance);

        $programme = ProgrammeSeance::pour($seance, $request->user());
        abort_if($programme->passages->isEmpty(), 404, 'Aucun passage au programme.');

        if ($format === 'xlsx') {
            return FichierExcel::envoyer($programme->excel(), $programme->nomFichier('xlsx'));
        }

        return response($programme->pdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$programme->nomFichier('pdf').'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
