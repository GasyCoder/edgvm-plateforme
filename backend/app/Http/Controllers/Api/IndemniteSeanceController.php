<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndemniteSeanceRequest;
use App\Models\Doctorant;
use App\Support\FichierWord;
use App\Support\IndemnitesSeance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Indemnités de séance : séances proposées, personnes à indemniser (modérateurs, ou jury d'une soutenance), et l'état en Word.
 */
class IndemniteSeanceController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('create', Doctorant::class);

        return response()->json(['seances' => IndemnitesSeance::seancesProposees(), 'montant' => IndemnitesSeance::MONTANT, 'titre' => IndemnitesSeance::TITRE]);
    }

    public function personnes(Request $request): JsonResponse
    {
        $this->authorize('create', Doctorant::class);
        $request->validate(
            ['seances' => ['required', 'array', 'min:1', 'max:'.IndemnitesSeance::SEANCES_MAX], 'seances.*' => ['integer']],
            ['seances.required' => 'Choisissez au moins une séance.', 'seances.max' => 'Choisissez '.IndemnitesSeance::SEANCES_MAX.' séances au plus.'],
        );

        return response()->json(['data' => IndemnitesSeance::personnes(array_map('intval', $request->input('seances')))]);
    }

    public function exporter(IndemniteSeanceRequest $request): StreamedResponse
    {
        $etat = $request->etat();
        abort_if($etat->lignes()->isEmpty(), 404, 'Personne à indemniser dans ces séances.');

        return FichierWord::envoyer($etat->word(), $etat->nomFichier());
    }
}
