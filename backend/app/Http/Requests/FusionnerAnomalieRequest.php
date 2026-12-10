<?php

namespace App\Http\Requests;

use App\Actions\FusionnerDoctorants;
use App\Models\Anomalie;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Fusion d'un doublon : le dossier à garder et, champ par champ, la valeur retenue (« garde » ou « absorbe »).
 */
class FusionnerAnomalieRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('gerer', Anomalie::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'garder' => ['required', 'string', 'max:64'],
            'choix' => ['nullable', 'array:'.implode(',', array_keys(FusionnerDoctorants::CHAMPS))],
            'choix.*' => [Rule::in(['garde', 'absorbe'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'garder.required' => 'Choisissez le dossier à garder.',
            'choix.*.in' => 'Choix invalide.',
        ];
    }
}
