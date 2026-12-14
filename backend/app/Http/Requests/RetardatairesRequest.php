<?php

namespace App\Http\Requests;

use App\Models\Doctorant;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Signale des doctorants comme retardataires, ou retire ce signalement (administration seulement).
 */
class RetardatairesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Doctorant::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['string', 'uuid'],
            'retardataire' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.*' => 'Choisissez de 1 à 500 doctorants.',
            'retardataire.*' => 'Indiquez si ces doctorants sont retardataires ou non.',
        ];
    }
}
