<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleUtilisateur;
use App\Enums\StatutDoctorant;
use App\Http\Controllers\Controller;
use App\Http\Requests\ResultatSoutenanceRequest;
use App\Http\Resources\SeanceResource;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\AnnonceSoutenance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Notification;

/**
 * Soutenances de thèse : annonce à tous les doctorants inscrits, résultat du jury.
 * Le planning, le jury et les convocations passent par les séances (`SeanceController`).
 */
class SoutenanceController extends Controller
{
    /**
     * Annonce la soutenance à tous les doctorants actifs ayant un compte actif (cloche et e-mail).
     * On peut l'annoncer de nouveau après une modification.
     */
    public function annoncer(Seance $seance): JsonResponse
    {
        $this->authorize('update', $seance);
        abort_unless($seance->estSoutenance(), 422, 'Seules les soutenances de thèse s\'annoncent à tous les doctorants.');
        abort_unless($seance->estModifiable(), 409, 'Séance annulée.');
        $seance->load(['passages.doctorant', 'passages.intervenants']);
        abort_if($seance->passages->isEmpty(), 422, 'Programmez d\'abord le doctorant qui soutient.');

        $notification = new AnnonceSoutenance($seance);
        $destinataires = 0;
        User::query()
            ->where('role', RoleUtilisateur::Doctorant->value)
            ->where('actif', true)
            ->whereHas('doctorant', fn (Builder $d) => $d->where('statut', StatutDoctorant::Actif->value))
            ->chunkById(200, function (Collection $comptes) use ($notification, &$destinataires): void {
                Notification::send($comptes, $notification);
                $destinataires += $comptes->count();
            });

        $seance->update(['annoncee_le' => now()]);

        return response()->json([
            'data' => new SeanceResource($seance->refresh()->load(SeanceController::RELATIONS)),
            'message' => "Soutenance annoncée à {$destinataires} doctorant(s), dans la plateforme et par e-mail.",
            'destinataires' => $destinataires,
        ]);
    }

    /**
     * Mention décernée par le jury (et observation) : base de l'attestation de soutenance.
     */
    public function resultat(ResultatSoutenanceRequest $request, Passage $passage): JsonResponse
    {
        $seance = $passage->seance;
        abort_unless($seance->estSoutenance(), 422, 'Le résultat se saisit pour une soutenance de thèse.');
        $donnees = $request->validated();

        $passage->update(['mention' => $donnees['mention'] ?? null, 'decision_observation' => $donnees['observation'] ?? null]);

        return response()->json(['data' => new SeanceResource($seance->refresh()->load(SeanceController::RELATIONS)), 'message' => 'Résultat de la soutenance enregistré.']);
    }
}
