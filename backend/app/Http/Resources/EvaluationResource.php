<?php

namespace App\Http\Resources;

use App\Models\ProcesVerbal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une évaluation (PV) dans la page de suivi de la scolarité.
 *
 * @mixin ProcesVerbal
 */
class EvaluationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $suivante = $this->inscriptionSuivante();

        return [
            'id' => $this->id,
            'doctorant' => [
                'id' => $this->doctorant->uuid,
                'nom_complet' => $this->doctorant->nomComplet(),
                'matricule' => $this->doctorant->matricule,
                'equipe' => $this->doctorant->equipeAccueil?->sigle,
            ],
            'niveau' => $this->niveau,
            'est_derogation' => $this->est_derogation,
            'evalue_le' => $this->evalue_le?->toDateString(),
            'seance' => $this->passage?->seance?->intitule(),
            'avis_comite' => $this->avis_comite->value,
            'avis_comite_libelle' => $this->avis_comite->libelle(),
            'admis' => $this->admis,
            'ajourne' => (bool) $this->ajourne,
            'decision_texte' => $this->decision_texte,
            'decision_conseil' => $this->decisionConseil(),
            'credits_accordes' => $this->credits_accordes,
            'rappels' => $this->rappels(),
            'inscription_suivante' => $suivante ? [
                'annee' => $suivante->anneeUniversitaire->libelle,
                'niveau' => $suivante->niveau->value,
                'statut_libelle' => $suivante->statut->libelle(),
            ] : null,
            'directeur' => $this->doctorant->directeur_these,
            'notifie_le' => $this->resultat_notifie_le?->toIso8601String(),
            'directeur_en_copie' => $this->directeur_en_copie,
            'a_renvoyer' => $this->resultat_a_renvoyer,
            'pdf_url' => route('proces-verbaux.pdf', $this->resource),
        ];
    }
}
