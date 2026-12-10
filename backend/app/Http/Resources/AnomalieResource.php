<?php

namespace App\Http\Resources;

use App\Models\Anomalie;
use App\Models\Doctorant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Anomalie
 */
class AnomalieResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_libelle' => $this->type->libelle(),
            'automatique' => $this->type->estAutomatique(),
            'statut' => $this->statut->value,
            'origine' => $this->origine,
            'details' => $this->details ?? [],
            'motif' => $this->motif,
            'action' => $this->action,
            'avant' => $this->avant,
            'doctorant' => $this->dossier($this->doctorant),
            'doctorant_lie' => $this->dossier($this->doctorantLie),
            'traitee_par' => $this->traiteePar?->name,
            'traitee_le' => $this->traitee_le?->toIso8601String(),
            'detectee_le' => $this->detectee_le?->toIso8601String(),
        ];
    }

    /**
     * @return array{uuid: string, nom: string, prenoms: ?string, matricule: ?string}|null
     */
    private function dossier(?Doctorant $doctorant): ?array
    {
        return $doctorant ? [
            'uuid' => $doctorant->uuid,
            'nom' => mb_strtoupper($doctorant->nom),
            'prenoms' => $doctorant->prenoms,
            'matricule' => $doctorant->matricule,
        ] : null;
    }
}
