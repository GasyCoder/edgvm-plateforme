<?php

namespace App\Http\Requests;

use App\Models\Inscription;
use App\Models\PieceJointe;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Bascule d'une inscription D3 de l'année en cours en dérogation : motif, période demandée et lettre de demande.
 */
class BasculeDerogationRequest extends FormRequest
{
    /** Périodes de dérogation proposées, en mois. */
    public const DUREES = [3, 6, 9, 12];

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
            'motif' => ['required', 'string', 'max:2000'],
            'duree_mois' => ['required', 'integer', 'in:'.implode(',', self::DUREES)],
            'demande' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.PieceJointe::TAILLE_MAX_KO],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $refus = $this->inscription()->refusBasculeDerogation();

            if ($refus !== null) {
                $validator->errors()->add('inscription', $refus);
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motif.required' => 'Indiquez la raison de la dérogation.',
            'motif.max' => 'Raison trop longue (2 000 caractères au plus).',
            'duree_mois.required' => 'Choisissez la période.',
            'duree_mois.in' => 'Période : 3, 6, 9 ou 12 mois.',
            'demande.required' => 'Joignez la demande du doctorant.',
            'demande.mimes' => 'La demande doit être un PDF, un JPG ou un PNG.',
            'demande.max' => 'Fichier trop lourd (10 Mo au plus).',
        ];
    }

    public function inscription(): Inscription
    {
        return $this->route('inscription');
    }
}
