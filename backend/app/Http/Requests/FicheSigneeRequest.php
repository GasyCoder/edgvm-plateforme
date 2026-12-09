<?php

namespace App\Http\Requests;

use App\Models\ProcesVerbal;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Scan ou photo de la fiche d'évaluation signée par le comité.
 */
class FicheSigneeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('procesVerbal'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'fichier' => ['required', 'file', 'mimes:'.implode(',', ProcesVerbal::EXTENSIONS), 'max:'.ProcesVerbal::TAILLE_MAX_KO],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fichier.required' => 'Choisissez le scan de la fiche signée.',
            'fichier.mimes' => 'Formats acceptés : PDF, JPG, PNG.',
            'fichier.max' => 'Le fichier ne doit pas dépasser 10 Mo.',
            'fichier.uploaded' => "Le fichier n'a pas pu être envoyé (il dépasse peut-être 10 Mo).",
        ];
    }
}
