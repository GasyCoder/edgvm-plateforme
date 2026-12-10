<?php

namespace App\Http\Resources;

use App\Models\DemandeDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DemandeDocument
 */
class DemandeDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document' => $this->document(),
            'modele_acte_id' => $this->modele_acte_id,
            'format' => $this->format->value,
            'format_libelle' => $this->format->libelle(),
            'exemplaires' => $this->exemplaires,
            'message' => $this->message,
            'statut' => $this->statut->value,
            'statut_libelle' => $this->statut->libelle(),
            'motif_refus' => $this->motif_refus,
            'acte' => $this->acte_id ? ['id' => $this->acte_id, 'pdf_url' => '/telechargements/actes/'.$this->acte_id.'.pdf'] : null,
            'doctorant' => $this->when($request->user()->estSuperAdmin(), fn () => [
                'id' => $this->doctorant->uuid,
                'nom_complet' => $this->doctorant->nomComplet(),
                'matricule' => $this->doctorant->matricule,
            ]),
            'demandee_le' => $this->created_at?->toIso8601String(),
            'prete_le' => $this->prete_le?->toIso8601String(),
            'remise_le' => $this->remise_le?->toIso8601String(),
            'traitee_le' => $this->traitee_le?->toIso8601String(),
        ];
    }
}
