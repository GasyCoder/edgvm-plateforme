<?php

namespace App\Http\Controllers\Api;

use App\Actions\AppliquerFraisInscription;
use App\Actions\BasculerEnDerogation;
use App\Enums\CodeRedoublement;
use App\Enums\StatutInscription;
use App\Enums\TypeInscription;
use App\Http\Controllers\Controller;
use App\Http\Requests\BasculeDerogationRequest;
use App\Http\Requests\BasculeDerogationsRequest;
use App\Http\Requests\DemandeDerogationRequest;
use App\Http\Requests\InscriptionRequest;
use App\Http\Resources\InscriptionResource;
use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\PieceJointe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class InscriptionController extends Controller
{
    public function store(InscriptionRequest $request, Doctorant $doctorant, AppliquerFraisInscription $appliquerFrais): InscriptionResource
    {
        $dejaInscrit = $doctorant->inscriptions()->where('statut', '!=', StatutInscription::Annulee->value)->exists();

        $inscription = $doctorant->inscriptions()->create([
            ...$this->donnees($request),
            'type' => $dejaInscrit ? TypeInscription::Reinscription : TypeInscription::Premiere,
            'code_redoublement' => $request->input('code_redoublement') ?? ($dejaInscrit ? null : CodeRedoublement::Nouveau),
            'date_inscription' => $request->input('date_inscription', now()->toDateString()),
        ]);

        if ($inscription->statut !== StatutInscription::Annulee) {
            $appliquerFrais($inscription, $request->user());
        }

        return new InscriptionResource($inscription->load(['anneeUniversitaire', 'frais']));
    }

    /**
     * Une inscription annulée annule aussi ses frais encore non réglés.
     */
    public function update(InscriptionRequest $request, Inscription $inscription): InscriptionResource
    {
        $inscription->update($this->donnees($request));

        if ($inscription->statut === StatutInscription::Annulee) {
            $inscription->frais()->whereNull('annule_le')->where('montant_paye', 0)
                ->update(['annule_le' => now(), 'motif_annulation' => 'Inscription annulée']);
        }

        return new InscriptionResource($inscription->load(['anneeUniversitaire', 'frais']));
    }

    /**
     * Bascule en dérogation d'une inscription D3 de l'année en cours (liste des doctorants).
     */
    public function basculerDerogation(BasculeDerogationRequest $request, Inscription $inscription, BasculerEnDerogation $basculer): InscriptionResource
    {
        $basculer($inscription, $request->string('motif')->trim()->toString(), $request->integer('duree_mois'), $request->file('demande'), $request->user());

        return new InscriptionResource($inscription->load(['anneeUniversitaire', 'frais', 'demandeDerogation']));
    }

    /**
     * Joint (ou remplace) la lettre de demande d'une dérogation déjà enregistrée, et/ou sa période.
     */
    public function completerDerogation(DemandeDerogationRequest $request, Inscription $inscription, BasculerEnDerogation $basculer): InscriptionResource
    {
        $basculer->completer($inscription, $request->file('demande'), $request->filled('duree_mois') ? $request->integer('duree_mois') : null, $request->user());

        return new InscriptionResource($inscription->load(['anneeUniversitaire', 'frais', 'demandeDerogation']));
    }

    /**
     * Bascule en lot depuis la sélection : tout ou rien, les fichiers déjà rangés sont retirés en cas d'échec.
     */
    public function basculerDerogations(BasculeDerogationsRequest $request, BasculerEnDerogation $basculer): JsonResponse
    {
        $inscriptions = $request->inscriptions()->keyBy('id');
        $motif = $request->string('motif')->trim()->toString();
        $chemins = [];

        try {
            $basculees = DB::transaction(function () use ($request, $inscriptions, $motif, $basculer, &$chemins): array {
                $basculees = [];

                foreach ($request->validated('lignes') as $index => $ligne) {
                    $inscription = $basculer($inscriptions[$ligne['inscription']], $motif, $request->integer('duree_mois'), $request->file("lignes.{$index}.demande"), $request->user());
                    $chemins[] = $inscription->demandeDerogation()->value('chemin');
                    $basculees[] = $inscription;
                }

                return $basculees;
            });
        } catch (\Throwable $erreur) {
            Storage::disk(PieceJointe::DISQUE)->delete(array_filter($chemins));

            throw $erreur;
        }

        $nombre = count($basculees);

        return response()->json([
            'data' => collect($basculees)->map(fn (Inscription $inscription) => (new InscriptionResource($inscription->load(['anneeUniversitaire', 'demandeDerogation'])))->resolve($request)),
            'message' => $nombre > 1 ? "{$nombre} doctorants passent en dérogation." : '1 doctorant passe en dérogation.',
        ]);
    }

    /**
     * Une inscription saisie par erreur peut être supprimée ; une inscription réelle s'annule (statut).
     */
    public function destroy(Inscription $inscription): Response|JsonResponse
    {
        $this->authorize('delete', $inscription);

        if ($inscription->frais()->where('montant_paye', '>', 0)->exists()) {
            return response()->json(['message' => 'Des paiements sont liés à cette inscription : annulez-la plutôt que de la supprimer.'], 409);
        }

        DB::transaction(function () use ($inscription): void {
            $inscription->frais()->delete();
            $inscription->delete();
        });

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function donnees(InscriptionRequest $request): array
    {
        $donnees = $request->safe()->except('date_inscription');

        if (! $request->boolean('est_derogation')) {
            $donnees = [...$donnees, 'est_derogation' => false, 'motif_derogation' => null, 'duree_derogation_mois' => null, 'demande_derogation_id' => null, 'decision_derogation' => null, 'date_decision_derogation' => null];
        }

        return $donnees;
    }
}
