<?php

namespace App\Http\Resources;

use App\Models\MembreEquipe;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Personnalité extérieure du comité de suivi d'un doctorant ; ses coordonnées sont réservées à la scolarité.
 *
 * @mixin MembreEquipe
 */
class PersonnaliteComiteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'nom_avec_titre' => $this->nomAvecTitre(),
            'etablissement' => $this->etablissement,
            $this->mergeWhen((bool) $request->user()?->estSuperAdmin(), fn () => [
                'id' => $this->id,
                'nom' => $this->nom,
                'titre' => $this->titre,
                'equipe' => $this->equipeAccueil?->sigle,
                'adresse' => $this->adresse,
                'email' => $this->email,
                'telephone' => $this->telephone,
            ]),
        ];
    }
}
