<?php

namespace App\Http\Requests;

use App\Models\Anomalie;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Mettre une anomalie de côté exige un motif : elle ne reviendra plus aux contrôles suivants.
 */
class IgnorerAnomalieRequest extends FormRequest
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
            'motif' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motif.required' => 'Indiquez pourquoi cette anomalie est ignorée.',
            'motif.max' => 'Le motif ne doit pas dépasser 500 caractères.',
        ];
    }
}
