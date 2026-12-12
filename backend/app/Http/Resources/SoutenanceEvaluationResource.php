<?php

namespace App\Http\Resources;

use App\Models\Passage;
use App\Support\AvisSoutenance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une soutenance tenue, dans les évaluations : résultat du jury et PV signé. Pour l'administration seulement.
 *
 * @mixin Passage
 */
class SoutenanceEvaluationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'seance_id' => $this->seance_id,
            'doctorant' => [
                'id' => $this->doctorant->uuid,
                'nom_complet' => $this->doctorant->nomComplet(),
                'matricule' => $this->doctorant->matricule,
                'equipe' => $this->doctorant->equipeAccueil?->sigle,
            ],
            'titre' => AvisSoutenance::titreThese($this->resource),
            'date' => $this->debut->toDateString(),
            'heure' => AvisSoutenance::heure($this->resource),
            'lieu' => $this->seance->lieu,
            'jury' => $this->juryDecrit(),
            'mention' => $this->mention?->value,
            'mention_libelle' => $this->mention?->libelle(),
            'observation' => $this->decision_observation,
            'pv' => $this->pv_soutenance_chemin ? [
                'nom' => $this->pv_soutenance_nom,
                'url' => "/telechargements/passages/{$this->id}/pv-soutenance?afficher=1",
            ] : null,
        ];
    }
}
