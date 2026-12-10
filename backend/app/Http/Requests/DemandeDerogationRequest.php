<?php

namespace App\Http\Requests;

use App\Enums\StatutInscription;
use App\Models\Inscription;
use App\Models\PieceJointe;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Lettre de demande et/ou période d'une dérogation déjà enregistrée (dérogations reprises sans leur lettre).
 */
class DemandeDerogationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->inscription());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'demande' => ['required_without:duree_mois', 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.PieceJointe::TAILLE_MAX_KO],
            'duree_mois' => ['nullable', 'integer', 'in:'.implode(',', BasculeDerogationRequest::DUREES)],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $inscription = $this->inscription();

            if (! $inscription->est_derogation) {
                $validator->errors()->add('inscription', 'Cette inscription n\'est pas une dérogation.');
            } elseif ($inscription->statut === StatutInscription::Annulee) {
                $validator->errors()->add('inscription', 'Cette inscription est annulée.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'demande.required_without' => 'Joignez la lettre de demande ou choisissez la période.',
            'demande.mimes' => 'La demande doit être un PDF, un JPG ou un PNG.',
            'demande.max' => 'Fichier trop lourd (10 Mo au plus).',
            'duree_mois.in' => 'Période : 3, 6, 9 ou 12 mois.',
        ];
    }

    public function inscription(): Inscription
    {
        return $this->route('inscription');
    }
}
