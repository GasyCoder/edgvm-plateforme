<?php

namespace App\Http\Controllers\Api;

use App\Actions\RappelerDepotLivre;
use App\Http\Controllers\Controller;
use App\Http\Requests\DossierTheseRequest;
use App\Http\Resources\DoctorantResource;
use App\Models\Doctorant;
use Illuminate\Http\JsonResponse;

/**
 * Parcours de la thèse avant la soutenance : dépôt du livre, commission de lecture, corrections, livre final ;
 * rappel du dépôt aux doctorants en dérogation.
 */
class DossierTheseController extends Controller
{
    public function update(DossierTheseRequest $request, Doctorant $doctorant): JsonResponse
    {
        $doctorant->update($request->validated());
        $doctorant->load(['passages.seance', 'passages.intervenants', 'commissionLecture.equipeAccueil']);

        return response()->json([
            'data' => (new DoctorantResource($doctorant))->resolve($request)['these'] ?? null,
            'message' => 'Parcours de la thèse enregistré.',
        ]);
    }

    /**
     * Rappel envoyé à la main (au plus un par semaine, comme le rappel automatique).
     */
    public function rappeler(Doctorant $doctorant, RappelerDepotLivre $rappeler): JsonResponse
    {
        $this->authorize('update', $doctorant);
        abort_if($doctorant->livre_depose_le !== null, 422, 'Le livre est déjà déposé.');

        if (! $rappeler($doctorant)) {
            return response()->json(['message' => $doctorant->user?->actif ? 'Un rappel est déjà parti il y a moins de 7 jours.' : 'Compte non activé : le doctorant ne peut pas recevoir de rappel.'], 422);
        }

        return response()->json(['message' => 'Rappel envoyé au doctorant (plateforme et e-mail).']);
    }
}
