<?php

namespace App\Http\Requests;

use App\Models\DocumentEcole;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Ajout (avec le fichier) ou modification (titre, description, cases, ordre) d'un document de l'École.
 */
class DocumentEcoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $document = $this->route('document');

        return $document instanceof DocumentEcole
            ? $this->user()->can('update', $document)
            : $this->user()->can('create', DocumentEcole::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $ajout = ! $this->route('document') instanceof DocumentEcole;

        return [
            'titre' => [$ajout ? 'required' : 'sometimes', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:1000'],
            'fichier' => $ajout ? ['required', 'file', 'mimes:'.implode(',', DocumentEcole::EXTENSIONS), 'max:'.DocumentEcole::TAILLE_MAX_KO] : ['prohibited'],
            'joindre_admission' => ['boolean'],
            'visible_doctorants' => ['boolean'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'titre.required' => 'Indiquez le titre du document.',
            'fichier.required' => 'Choisissez le fichier.',
            'fichier.mimes' => 'PDF, Word (doc, docx) ou image (jpg, png) seulement.',
            'fichier.max' => 'Fichier trop lourd (10 Mo au plus).',
            'fichier.prohibited' => 'Pour changer de fichier, supprimez le document et ajoutez-le de nouveau.',
        ];
    }
}
