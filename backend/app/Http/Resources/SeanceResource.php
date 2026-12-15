<?php

namespace App\Http\Resources;

use App\Enums\RoleIntervenant;
use App\Enums\StatutSeance;
use App\Models\ProcesVerbal;
use App\Models\Seance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Seance
 */
class SeanceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        /* Présentation de projet : PV seulement pour un doctorant déjà inscrit (cas spécial) */
        $evaluee = ProcesVerbal::seanceConcernee($this->resource)
            || ($this->relationLoaded('passages') && $this->statut !== StatutSeance::Annulee && $this->aDesCasSpeciaux());

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_libelle' => $this->type->libelle(),
            'titre' => $this->titre,
            'description' => $this->description,
            'lieu' => $this->lieu,
            'date' => $this->date->toDateString(),
            'heure_debut' => substr((string) $this->heure_debut, 0, 5),
            'heure_fin' => $this->when($this->relationLoaded('passages'), fn () => $this->passages->max('fin')?->format('H:i')),
            'duree_passage' => $this->duree_passage,
            'duree_questions' => $this->duree_questions,
            'pause' => $this->pause,
            'suit_seance_id' => $this->suit_seance_id,
            'ecart_suite' => $this->ecart_suite,
            'pauses' => (object) ($this->pauses ?? []),
            'precedente' => $this->when($this->relationLoaded('passages'), fn (): ?array => ($precedente = $this->precedente) === null ? null : [
                'id' => $precedente->id, 'titre' => $precedente->titre, 'heure_fin' => $precedente->finPrevue()->format('H:i'),
            ]),
            'suivante' => $this->when($this->relationLoaded('passages'), fn (): ?array => ($suivante = $this->suivante) === null ? null : [
                'id' => $suivante->id, 'titre' => $suivante->titre, 'heure_debut' => $suivante->commencement()->format('H:i'),
            ]),
            'annee_universitaire_id' => $this->annee_universitaire_id,
            'exige_paiement_solde' => $this->exige_paiement_solde,
            'pour_candidats' => $this->pourCandidats(),
            'est_soutenance' => $this->estSoutenance(),
            'fiches_evaluation' => $evaluee,
            'fiches_candidature' => $this->pourCandidats(),
            'saisie_pv_ouverte' => $evaluee && ! $this->date->isFuture(),
            'roles' => array_map(fn (RoleIntervenant $role) => ['valeur' => $role->value, 'libelle' => $role->libelle()], RoleIntervenant::pour($this->type)),
            'annoncee_le' => $this->annoncee_le?->toIso8601String(),
            'statut' => $this->statut->value,
            'statut_libelle' => $this->statut->libelle(),
            'convocations_envoyees_le' => $this->convocations_envoyees_le?->toIso8601String(),
            'passages_count' => $this->whenCounted('passages'),
            'passages' => $this->whenLoaded('passages', fn () => PassageResource::collection($this->resource->passagesVisiblesPour($user))),
            'peut' => ['modifier' => $user->can('update', $this->resource), 'telecharger_programme' => $user->can('programme', $this->resource)],
        ];
    }
}
