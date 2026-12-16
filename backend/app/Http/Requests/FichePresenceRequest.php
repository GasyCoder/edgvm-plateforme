<?php

namespace App\Http\Requests;

use App\Models\Doctorant;
use App\Support\FichePresence;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Fiche de présence vierge à imprimer. Réservée à l'administration.
 */
class FichePresenceRequest extends FormRequest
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
            'titre' => ['required', 'string', 'max:'.FichePresence::TITRE_MAX],
            'lignes' => ['required', 'integer', 'between:1,'.FichePresence::LIGNES_MAX],
            'orientation' => ['nullable', Rule::in(array_keys(FichePresence::PAR_FEUILLE))],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'lieu' => ['nullable', 'string', 'max:'.FichePresence::LIEU_MAX],
            'colonne' => ['nullable', 'string', 'max:'.FichePresence::COLONNE_MAX],
            'demi_journees' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'titre.required' => 'Écrivez le titre de la fiche.',
            'titre.*' => 'Le titre ne doit pas dépasser '.FichePresence::TITRE_MAX.' caractères.',
            'lignes.*' => 'Choisissez entre 1 et '.FichePresence::LIGNES_MAX.' lignes.',
            'orientation.*' => 'Choisissez paysage ou portrait.',
            'date.*' => 'Cette date n\'est pas reconnue.',
            'lieu.*' => 'Le lieu ne doit pas dépasser '.FichePresence::LIEU_MAX.' caractères.',
            'colonne.*' => 'Le nom de la colonne ne doit pas dépasser '.FichePresence::COLONNE_MAX.' caractères.',
            'demi_journees.*' => 'Choisissez une signature, ou une le matin et une l\'après-midi.',
        ];
    }

    public function fiche(): FichePresence
    {
        return new FichePresence(
            titre: $this->string('titre')->squish()->toString(),
            lignes: $this->integer('lignes'),
            orientation: $this->input('orientation') ?? 'paysage',
            date: $this->filled('date') ? Carbon::createFromFormat('!Y-m-d', $this->input('date')) : null,
            lieu: $this->string('lieu')->squish()->toString() ?: null,
            colonne: $this->string('colonne')->squish()->toString() ?: null,
            demiJournees: $this->boolean('demi_journees'),
        );
    }
}
