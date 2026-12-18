<?php

namespace App\Http\Requests;

use App\Models\Doctorant;
use App\Support\ListeDoctorants;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Liste à imprimer : doctorants ou candidats (filtres de leur page, ou personnes choisies dans « ids »),
 * personnes d'une séance, ou doctorants évalués dans les séances choisies (« evaluations », 0 : évalués hors séance ; « niveaux »).
 * Réservée à l'administration.
 */
class ListeDoctorantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Doctorant::class);
    }

    /**
     * @return array<string, array<int, ValidationRule|Rule|string|object>>
     */
    public function rules(): array
    {
        return [
            'qui' => ['nullable', Rule::in(['doctorants', 'candidats'])],
            'seance' => ['nullable', 'integer', Rule::exists('seances', 'id')],
            'evaluations' => ['nullable', 'array', 'max:100'],
            'evaluations.*' => ['integer', 'min:0'],
            'niveaux' => ['nullable', 'array'],
            'niveaux.*' => [Rule::in(['D1', 'D2', 'D3'])],
            'titre' => ['nullable', 'string', 'max:'.ListeDoctorants::TITRE_MAX],
            'ordre' => ['nullable', Rule::in(ListeDoctorants::ORDRES)],
            'colonnes' => ['nullable', 'array'],
            'colonnes.*' => [Rule::in(array_keys(ListeDoctorants::COLONNES))],
            'ids' => ['nullable', 'array', 'max:500'],
            'ids.*' => ['string', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'qui.*' => 'Choisissez les doctorants ou les candidats.',
            'seance.*' => 'Cette séance n\'existe plus.',
            'evaluations.*' => 'Choisissez les séances évaluées.',
            'niveaux.*' => 'Choisissez D1, D2 ou D3.',
            'titre.*' => 'Le titre ne doit pas dépasser '.ListeDoctorants::TITRE_MAX.' caractères.',
            'ordre.*' => 'Cet ordre n\'est pas proposé.',
            'colonnes.*' => 'Cette colonne n\'est pas proposée.',
            'ids.*' => 'Choisissez 500 personnes au plus.',
        ];
    }

    public function candidats(): bool
    {
        return $this->input('qui') === 'candidats';
    }
}
