<?php

namespace App\Http\Controllers\Api;

use App\Enums\StatutSeance;
use App\Http\Controllers\Controller;
use App\Http\Requests\EnvoyerProgrammeRequest;
use App\Models\Seance;
use App\Notifications\ProgrammeSeanceEnvoye;
use App\Support\FichierExcel;
use App\Support\ProgrammeSeance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fiche de programme d'une séance : téléchargée en PDF ou en Excel, ou envoyée à une adresse e-mail saisie.
 */
class ProgrammeSeanceController extends Controller
{
    public function __invoke(Request $request, Seance $seance, string $format): Response|StreamedResponse
    {
        $this->authorize('programme', $seance);

        /* Un doctorant lit le programme complet, en PDF seulement : le même que celui joint à sa convocation */
        $lecteur = $request->user()->estDoctorant();
        abort_if($lecteur && $format !== 'pdf', 403);

        $programme = $lecteur ? ProgrammeSeance::complet($seance) : ProgrammeSeance::pour($seance, $request->user());
        abort_if($programme->passages->isEmpty(), 404, 'Aucun passage au programme.');

        if ($format === 'xlsx') {
            return FichierExcel::envoyer($programme->excel(), $programme->nomFichier('xlsx'));
        }

        return response($lecteur ? $programme->pdfEnMemoire() : $programme->pdf(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$programme->nomFichier('pdf').'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Envoie le programme à une adresse, sans convoquer personne : entier, ou le seul passage choisi.
     */
    public function envoyer(EnvoyerProgrammeRequest $request, Seance $seance): JsonResponse
    {
        abort_if($seance->statut === StatutSeance::Annulee, 409, 'Séance annulée.');
        abort_if($seance->passages()->doesntExist(), 422, 'Aucun passage au programme.');

        $email = $request->validated('email');
        Notification::route('mail', $email)->notify(new ProgrammeSeanceEnvoye($seance, $request->passage()));

        return response()->json(['message' => "Programme envoyé à {$email}."]);
    }
}
