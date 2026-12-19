<?php

namespace App\Http\Controllers\Api;

use App\Actions\EnregistrerComiteSuivi;
use App\Http\Controllers\Controller;
use App\Http\Requests\ComiteSuiviRequest;
use App\Http\Resources\PersonnaliteComiteResource;
use App\Models\Doctorant;
use Illuminate\Http\JsonResponse;

/**
 * Comité de suivi de thèse : les deux personnalités extérieures d'un doctorant, imprimées sur ses formulaires.
 */
class ComiteSuiviController extends Controller
{
    public function update(ComiteSuiviRequest $request, Doctorant $doctorant, EnregistrerComiteSuivi $enregistrer): JsonResponse
    {
        abort_if($doctorant->estCandidat(), 422, 'Le comité de suivi se compose après l\'admission.');
        $enregistrer($doctorant, $request->validated('personnalites'));

        return response()->json([
            'data' => PersonnaliteComiteResource::collection($doctorant->comiteSuivi()->with('equipeAccueil')->get()),
            'message' => 'Comité de suivi enregistré.',
        ]);
    }
}
