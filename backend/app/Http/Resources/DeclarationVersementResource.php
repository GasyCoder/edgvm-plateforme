<?php

namespace App\Http\Resources;

use App\Models\DeclarationVersement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DeclarationVersement
 */
class DeclarationVersementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $admin = $request->user()->estSuperAdmin();

        return [
            'id' => $this->id,
            'objet' => $this->objet(),
            'frais' => $this->frais,
            'autre_motif' => $this->autre_motif,
            'montant' => $this->montant,
            'date_versement' => $this->date_versement->toDateString(),
            'mode' => $this->mode->value,
            'mode_libelle' => $this->mode->libelle(),
            'numero_recu' => $this->numero_recu,
            'reference' => $this->reference,
            'reference_paiement' => $this->referencePaiement(),
            'nom_payeur' => $this->nom_payeur,
            'message' => $this->message,
            'statut' => $this->statut->value,
            'statut_libelle' => $this->statut->libelle(),
            'motif_refus' => $this->motif_refus,
            'envoyee_le' => $this->created_at?->toIso8601String(),
            'traitee_le' => $this->traitee_le?->toIso8601String(),
            'justificatif' => [
                'nom' => $this->justificatif_nom,
                'type' => $this->justificatif_type,
                'taille' => $this->justificatif_taille,
                'est_image' => str_starts_with($this->justificatif_type, 'image/'),
                'url' => '/telechargements/versements/'.$this->id.'/justificatif',
            ],
            'paiement' => $this->whenLoaded('paiement', fn () => $this->paiement ? [
                'numero_recu' => $this->paiement->numero_recu,
                'url_recu' => '/telechargements/paiements/'.$this->paiement->id.'/recu.pdf',
                'annule' => $this->paiement->estAnnule(),
            ] : null),
            'doctorant' => $this->when($admin && $this->resource->relationLoaded('doctorant'), fn () => [
                'id' => $this->doctorant->uuid,
                'nom_complet' => $this->doctorant->nomComplet(),
                'matricule' => $this->doctorant->matricule,
            ]),
            'traitee_par' => $this->when($admin && $this->resource->relationLoaded('traiteePar'), fn () => $this->traiteePar?->name),
        ];
    }
}
