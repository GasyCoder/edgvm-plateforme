<?php

namespace App\Http\Requests;

use App\Models\ProcesVerbal;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Renvoi, à tout moment, de l'e-mail déjà envoyé à des candidats : décision (ajourné, non admis) ou admission.
 */
class RenvoyerCandidaturesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ProcesVerbal::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'passages' => ['required', 'array', 'min:1', 'max:300'],
            'passages.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'passages.required' => 'Cochez au moins un candidat.',
            'passages.min' => 'Cochez au moins un candidat.',
            'passages.max' => 'Pas plus de 300 candidats à la fois.',
        ];
    }
}
