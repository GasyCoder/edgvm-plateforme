<?php

namespace App\Http\Requests;

use App\Models\Seance;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ordre voulu des modérateurs (ou du jury) sur un ou plusieurs passages d'une séance.
 */
class OrdreIntervenantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Seance $seance */
        $seance = $this->route('seance');

        return $this->user()->can('update', $seance);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Seance $seance */
        $seance = $this->route('seance');

        return [
            'passages' => ['required', 'array', 'min:1', 'max:200'],
            'passages.*' => ['integer', 'distinct', Rule::exists('passages', 'id')->where('seance_id', $seance->id)],
            'membres' => ['required', 'array', 'min:1', 'max:30'],
            'membres.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'passages.required' => 'Choisissez au moins un passage.',
            'passages.*.exists' => 'Ce passage n\'est plus dans la séance : la page est rechargée.',
            'membres.required' => 'Indiquez l\'ordre des modérateurs.',
        ];
    }
}
