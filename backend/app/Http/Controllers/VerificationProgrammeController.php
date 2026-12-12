<?php

namespace App\Http\Controllers;

use App\Models\Seance;
use App\Support\ProgrammeSeance;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Page publique de vérification d'une fiche de programme (QR code imprimé) : la séance, les horaires et les initiales,
 * de quoi comparer avec le papier sans publier les noms.
 */
class VerificationProgrammeController extends Controller
{
    public function __invoke(Request $request, string $code): Response
    {
        $seance = Seance::query()->with(['passages.doctorant.equipeAccueil', 'passages.intervenants'])->where('code_verification', $code)->first();

        return response()->view('verification.programme', [
            'seance' => $seance,
            'etat' => $seance ? ProgrammeSeance::etatFiche($seance, $request->query('v')) : null,
            'passages' => $seance ? ProgrammeSeance::passagesPublics($seance) : collect(),
        ], $seance ? 200 : 404);
    }
}
