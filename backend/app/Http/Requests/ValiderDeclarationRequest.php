<?php

namespace App\Http\Requests;

use App\Models\TypeFrais;
use Illuminate\Validation\Rule;

/**
 * Validation d'un versement déclaré : un paiement, et les frais payés qui ne sont pas encore dans le dossier du doctorant
 * (tarif de l'École ou frais libre), ajoutés au même moment.
 */
class ValiderDeclarationRequest extends PaiementRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'nouveaux_frais' => ['nullable', 'array', 'max:20'],
            'nouveaux_frais.*.type_frais_id' => ['nullable', 'integer', 'distinct', Rule::exists(TypeFrais::class, 'id')->where('actif', true)],
            'nouveaux_frais.*.libelle' => ['required_without:nouveaux_frais.*.type_frais_id', 'nullable', 'string', 'max:120'],
            'nouveaux_frais.*.montant' => ['required', 'integer', 'min:1', 'max:100000000'],
            /* Montant total du frais s'il n'a pas de tarif pour ce doctorant ; par défaut le tarif, ou ce qui est payé */
            'nouveaux_frais.*.montant_du' => ['nullable', 'integer', 'min:1', 'max:100000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'nouveaux_frais.*.type_frais_id.exists' => 'Un des tarifs choisis n\'existe plus. Rechargez la page.',
            'nouveaux_frais.*.libelle.required_without' => 'Indiquez le nom du frais.',
            'nouveaux_frais.*.montant.required' => 'Indiquez le montant payé pour chaque frais coché.',
            'nouveaux_frais.*.montant.min' => 'Indiquez le montant payé pour chaque frais coché.',
        ];
    }
}
