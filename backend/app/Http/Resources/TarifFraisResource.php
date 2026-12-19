<?php

namespace App\Http\Resources;

use App\Models\Doctorant;
use App\Models\Inscription;
use App\Models\TypeFrais;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Tarif de l'École vu par un doctorant : son montant, et celui des autres niveaux s'ils sont différents.
 *
 * @mixin TypeFrais
 */
class TarifFraisResource extends JsonResource
{
    public function __construct(TypeFrais $type, private readonly Doctorant $doctorant, private readonly ?Inscription $inscription = null, private readonly bool $dejaApplique = false)
    {
        parent::__construct($type);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $etranger = $this->estTarifEtranger($this->doctorant);
        $selonNiveau = ! $etranger && $this->varieSelonNiveau();

        return [
            'id' => $this->id,
            'libelle' => $this->libelle,
            'description' => $this->description,
            /* Sans inscription cette année, le tarif dépend encore du niveau : pas de montant à lui */
            'montant' => $selonNiveau && ! $this->inscription ? null : $this->montantPour($this->inscription, $this->doctorant),
            'niveau' => $selonNiveau && $this->inscription ? $this->cleNiveau($this->inscription) : null,
            'montants_niveaux' => $selonNiveau ? $this->montants_niveaux : null,
            'etranger' => $etranger,
            'obligatoire' => $this->obligatoire,
            'echeance' => $this->echeance,
            'delai_jours' => $this->delai_jours,
            'tranches' => $this->tranches,
            /* Déjà dans ses frais cette année, réglé ou non */
            'deja_applique' => $this->dejaApplique,
        ];
    }
}
