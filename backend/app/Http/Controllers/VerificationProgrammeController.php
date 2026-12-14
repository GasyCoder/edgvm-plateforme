<?php

namespace App\Http\Controllers;

use App\Models\Seance;
use App\Support\ProgrammeSeance;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * Page publique de vérification d'une fiche de programme (QR code imprimé) : la séance, les horaires et les initiales,
 * de quoi comparer avec le papier sans publier les noms. Une fiche personnelle (`p`) ne montre que son passage.
 */
class VerificationProgrammeController extends Controller
{
    public function __invoke(Request $request, string $code): Response
    {
        $seance = Seance::query()->with(['passages.doctorant.equipeAccueil', 'passages.intervenants'])->where('code_verification', $code)->first();
        $personnel = $request->has('p') ? (int) filter_var($request->query('p'), FILTER_VALIDATE_INT) : null;
        $passages = collect($seance?->passages)->when($personnel !== null, fn (Collection $tous) => $tous->where('id', $personnel)->values());

        return response()->view('verification.programme', [
            'seance' => $seance,
            'etat' => $seance ? ProgrammeSeance::etatFiche($seance, $request->query('v'), $passages, $personnel) : null,
            'passages' => ProgrammeSeance::passagesPublics($passages),
            'personnel' => $personnel !== null,
        ], $seance ? 200 : 404);
    }
}
