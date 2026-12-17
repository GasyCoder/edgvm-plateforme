<?php

namespace App\Http\Requests;

use App\Models\ProcesVerbal;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Bloque ou autorise l'envoi des résultats d'évaluation (administration seulement).
 */
class ReglerEnvoiResultatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ProcesVerbal::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return ['bloque' => ['required', 'boolean']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['bloque.required' => 'Indiquez si l\'envoi est bloqué.'];
    }
}
