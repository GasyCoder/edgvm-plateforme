<?php

namespace App\Http\Controllers\Api;

use App\Enums\RoleUtilisateur;
use App\Enums\StatutDoctorant;
use App\Http\Controllers\Controller;
use App\Http\Requests\PvSoutenanceRequest;
use App\Http\Requests\ResultatSoutenanceRequest;
use App\Http\Resources\SeanceResource;
use App\Http\Resources\SoutenanceEvaluationResource;
use App\Jobs\EnvoyerDiffusion;
use App\Models\Passage;
use App\Models\Seance;
use App\Models\User;
use App\Notifications\AnnonceSoutenance;
use App\Support\AvisSoutenance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

        /* Annoncée d'abord : l'avis joint n'est plus « provisoire », il est signé */
        $seance->update(['annoncee_le' => now()]);
        $avisJoint = $seance->passages()->with(AvisSoutenance::RELATIONS)->get()->every(fn (Passage $passage): bool => AvisSoutenance::manques($passage) === []);
        $destinataires = 0;
        User::query()
            ->where('role', RoleUtilisateur::Doctorant->value)
            ->where('actif', true)
            ->whereHas('doctorant', fn (Builder $d) => $d->where('statut', StatutDoctorant::Actif->value))
            ->chunkById(200, function (Collection $comptes) use ($seance, &$destinataires): void {
                /* Un e-mail toutes les 3 secondes, la cloche tout de suite : un envoi en rafale passe pour du courrier indésirable */
                $comptes->each(function (User $compte) use ($seance, &$destinataires): void {
                    $compte->notify((new AnnonceSoutenance($seance))->delay(['mail' => $destinataires * EnvoyerDiffusion::INTERVALLE_SECONDES]));
                    $destinataires++;
                });
            });

        return response()->json([
            'data' => new SeanceResource($seance->refresh()->load(SeanceController::RELATIONS)),
            'message' => "Soutenance annoncée à {$destinataires} doctorant(s), dans la plateforme et par e-mail".($avisJoint ? ', avec l\'avis de soutenance' : '').'.',
            'avis_joint' => $avisJoint,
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

    /**
     * Scan du PV signé par le jury ; un nouveau dépôt remplace le précédent.
     */
    public function deposerPv(PvSoutenanceRequest $request, Passage $passage): JsonResponse
    {
        abort_unless($passage->seance->estSoutenance(), 422, 'Le PV de soutenance se joint à une soutenance de thèse.');
        $fichier = $request->file('fichier');
        $ancien = $passage->pv_soutenance_chemin;
        $extension = strtolower($fichier->getClientOriginalExtension() ?: $fichier->extension());

        $passage->update([
            'pv_soutenance_chemin' => $fichier->storeAs('pv-soutenances', Str::uuid().'.'.$extension, Passage::DISQUE),
            'pv_soutenance_nom' => mb_substr($fichier->getClientOriginalName(), -190),
            'pv_soutenance_type' => $fichier->getMimeType() ?? 'application/octet-stream',
        ]);

        if ($ancien) {
            Storage::disk(Passage::DISQUE)->delete($ancien);
        }

        return response()->json(['data' => new SoutenanceEvaluationResource($passage->load(AvisSoutenance::RELATIONS)), 'message' => 'PV signé joint à la soutenance.']);
    }

    public function retirerPv(Passage $passage): JsonResponse
    {
        $this->authorize('update', $passage->seance);

        if ($passage->pv_soutenance_chemin) {
            Storage::disk(Passage::DISQUE)->delete($passage->pv_soutenance_chemin);
        }
        $passage->update(['pv_soutenance_chemin' => null, 'pv_soutenance_nom' => null, 'pv_soutenance_type' => null]);

        return response()->json(['data' => new SoutenanceEvaluationResource($passage->load(AvisSoutenance::RELATIONS)), 'message' => 'PV signé retiré.']);
    }

    /**
     * « ?afficher=1 » ouvre le PDF ou l'image dans le navigateur ; sinon le fichier se télécharge.
     */
    public function telechargerPv(Request $request, Passage $passage): StreamedResponse
    {
        $this->authorize('update', $passage->seance);
        abort_unless($passage->pv_soutenance_chemin && Storage::disk(Passage::DISQUE)->exists($passage->pv_soutenance_chemin), 404, 'Fichier introuvable.');
        $sAffiche = $passage->pv_soutenance_type === 'application/pdf' || str_starts_with((string) $passage->pv_soutenance_type, 'image/');

        return Storage::disk(Passage::DISQUE)->response($passage->pv_soutenance_chemin, $passage->pv_soutenance_nom, [
            'Content-Type' => $passage->pv_soutenance_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $request->boolean('afficher') && $sAffiche ? 'inline' : 'attachment');
    }
}
