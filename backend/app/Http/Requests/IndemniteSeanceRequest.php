<?php

namespace App\Http\Requests;

use App\Models\Doctorant;
use App\Models\Seance;
use App\Support\IndemnitesSeance;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * État des indemnités de séance (Word) : séances choisies, montant commun, montants changés et personnes retirées. Réservé à l'administration.
 */
class IndemniteSeanceRequest extends FormRequest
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
            'seances' => ['required', 'array', 'min:1', 'max:'.IndemnitesSeance::SEANCES_MAX],
            'seances.*' => ['integer', Rule::exists('seances', 'id')],
            'titre' => ['nullable', 'string', 'max:'.IndemnitesSeance::TITRE_MAX],
            'montant' => ['nullable', 'integer', 'between:0,'.IndemnitesSeance::MONTANT_MAX],
            'montants' => ['nullable', 'array'],
            'montants.*' => ['integer', 'between:0,'.IndemnitesSeance::MONTANT_MAX],
            'retires' => ['nullable', 'array'],
            'retires.*' => ['integer'],
            'jours' => ['nullable', 'array'],
            'jours.*' => ['integer', 'between:1,'.IndemnitesSeance::JOURS_MAX],
            'periode' => ['nullable', 'string', 'max:'.IndemnitesSeance::PERIODE_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'seances.required' => 'Choisissez au moins une séance.',
            'seances.max' => 'Choisissez '.IndemnitesSeance::SEANCES_MAX.' séances au plus.',
            'seances.*' => 'Une des séances choisies n\'existe plus.',
            'titre.*' => 'Le titre ne doit pas dépasser '.IndemnitesSeance::TITRE_MAX.' caractères.',
            'montant.*' => 'Le montant doit être un nombre entier d\'ariary, entre 0 et '.number_format(IndemnitesSeance::MONTANT_MAX, 0, ',', ' ').' Ar.',
            'montants.*' => 'Chaque montant doit être un nombre entier d\'ariary, entre 0 et '.number_format(IndemnitesSeance::MONTANT_MAX, 0, ',', ' ').' Ar.',
            'retires.*' => 'La liste des personnes retirées n\'est pas reconnue.',
            'jours.*' => 'Le nombre de jours doit être entre 1 et '.IndemnitesSeance::JOURS_MAX.'.',
            'periode.*' => 'La période ne doit pas dépasser '.IndemnitesSeance::PERIODE_MAX.' caractères.',
        ];
    }

    public function etat(): IndemnitesSeance
    {
        $montants = [];
        foreach ((array) $this->input('montants', []) as $id => $montant) {
            $montants[(int) $id] = (int) $montant;
        }

        $jours = [];
        foreach ((array) $this->input('jours', []) as $id => $nombre) {
            $jours[(int) $id] = (int) $nombre;
        }

        return new IndemnitesSeance(
            titre: $this->string('titre')->squish()->toString() ?: IndemnitesSeance::TITRE,
            seances: Seance::query()->whereKey($this->input('seances'))->get(),
            montant: $this->filled('montant') ? $this->integer('montant') : IndemnitesSeance::MONTANT,
            montants: $montants,
            retires: array_map('intval', (array) $this->input('retires', [])),
            jours: $jours,
            periode: $this->string('periode')->squish()->upper()->toString() ?: null,
        );
    }
}
