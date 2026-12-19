<?php

namespace App\Http\Requests;

use App\Models\DocumentEcole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Ajout (avec le fichier) ou modification (titre, description, niveaux, cases, ordre, fichier remplacé) d'un document de l'École.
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
            'niveaux' => ['nullable', 'array'],
            'niveaux.*' => ['string', 'distinct', Rule::in(DocumentEcole::NIVEAUX)],
            'fichier' => [$ajout ? 'required' : 'sometimes', 'file', 'mimes:'.implode(',', DocumentEcole::EXTENSIONS), 'max:'.DocumentEcole::TAILLE_MAX_KO],
            'joindre_admission' => ['boolean'],
            'visible_doctorants' => ['boolean'],
            'archive' => ['sometimes', 'boolean'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    /** Niveaux cochés, dans l'ordre ; aucun : document pour tous (null). */
    public function niveaux(): ?array
    {
        $niveaux = array_values(array_intersect(DocumentEcole::NIVEAUX, (array) $this->validated('niveaux', [])));

        return $niveaux === [] ? null : $niveaux;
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
            'niveaux.*.in' => 'Niveau inconnu (D1, D2 ou D3).',
        ];
    }
}
