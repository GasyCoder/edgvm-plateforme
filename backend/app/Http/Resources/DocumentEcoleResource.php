<?php

namespace App\Http\Resources;

use App\Models\DocumentEcole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DocumentEcole
 */
class DocumentEcoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'description' => $this->description,
            'niveaux' => $this->niveaux ?? [],
            'nom_original' => $this->nom_original,
            'type_mime' => $this->type_mime,
            'taille' => $this->taille,
            'affichable' => $this->peutSAfficher(),
            'joindre_admission' => $this->joindre_admission,
            'visible_doctorants' => $this->visible_doctorants,
            'archive_le' => $this->archive_le?->toIso8601String(),
            'ordre' => $this->ordre,
            'url' => '/telechargements/documents-ecole/'.$this->id,
            'ajoute_le' => $this->created_at?->toIso8601String(),
        ];
    }
}
