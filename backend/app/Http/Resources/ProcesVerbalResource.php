<?php

namespace App\Http\Resources;

use App\Models\ProcesVerbal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProcesVerbal
 */
class ProcesVerbalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $entete = [
            'id' => $this->id,
            'passage_id' => $this->passage_id,
            'seance' => $this->whenLoaded('passage', fn () => $this->passage ? [
                'id' => $this->passage->seance->id,
                'intitule' => $this->passage->seance->intitule(),
                'type_libelle' => $this->passage->seance->type->libelle(),
                'date' => $this->passage->seance->date->toDateString(),
            ] : null),
            'niveau' => $this->niveau,
            'est_derogation' => $this->est_derogation,
            'evalue_le' => $this->evalue_le->toDateString(),
        ];

        /* Pas encore notifié : le doctorant sait seulement que son résultat est en attente */
        if ($user->estDoctorant() && ! $this->resource->resultatAnnonce()) {
            return [...$entete, 'en_attente' => true, 'rappels' => []];
        }

        return [
            ...$entete,
            'en_attente' => false,
            'version' => $this->version->value,
            'version_libelle' => $this->version->libelle(),
            'libelles' => $this->version->libelles(),
            'avis_rapport' => $this->avis_rapport?->value,
            'avis_rapport_libelle' => $this->avis_rapport?->libelle(),
            'remarques_rapport' => $this->remarques_rapport,
            'credits_accordes' => $this->credits_accordes,
            'articles_publies' => $this->articles_publies,
            'avis_document' => $this->avis_document?->value,
            'avis_document_libelle' => $this->avis_document?->libelle(),
            'remarques_ecole' => $this->when($user->can('viewRemarquesEcole', $this->resource), $this->remarques_ecole),
            'formations_suivies' => $this->formations_suivies,
            'avis_comite' => $this->avis_comite->value,
            'avis_comite_libelle' => $this->avis_comite->libelle(),
            'remarques_generales' => $this->remarques_generales,
            'observation_comite' => $this->observation_comite,
            'derogation_a_deposer' => $this->derogation_a_deposer,
            'admis' => $this->admis,
            'ajourne' => (bool) $this->ajourne,
            'decision_texte' => $this->decision_texte,
            'decision_conseil' => $this->decisionConseil(),
            'decision_imprimee' => ! $this->concerneDerogation(),
            'modalite_audition' => $this->modaliteAudition()?->value,
            'fiche_signee' => $this->aFicheSignee() ? [
                'nom' => $this->fiche_signee_nom,
                'taille' => $this->fiche_signee_taille,
                'url' => route('proces-verbaux.fiche-signee', $this->resource, false).($this->ficheSigneeSAffiche() ? '?afficher=1' : ''),
            ] : null,
            'rappels' => $this->rappels(),
            'saisi_par' => $this->when($user->estSuperAdmin(), fn () => $this->saisiPar?->name),
            'notifie_le' => $this->when($user->estSuperAdmin(), fn () => $this->resultat_notifie_le?->toIso8601String()),
            'modifie_le' => $this->updated_at?->toIso8601String(),
        ];
    }
}
