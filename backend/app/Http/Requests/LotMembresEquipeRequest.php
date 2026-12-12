<?php

namespace App\Http\Requests;

use App\Enums\FonctionMembre;
use App\Models\MembreEquipe;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Action sur plusieurs membres d'équipe cochés dans la liste : suppression, changement d'équipe, ou modification de l'équipe,
 * de la fonction et du grade (seuls les champs envoyés changent). Le responsable se choisit personne par personne.
 */
class LotMembresEquipeRequest extends FormRequest
{
    private const MODIFIABLES = ['equipe_accueil_id', 'fonction', 'titre'];

    public function authorize(): bool
    {
        return $this->user()->can('create', MembreEquipe::class);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('titre'))) {
            $this->merge(['titre' => Str::squish($this->input('titre')) ?: null]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:300'],
            'ids.*' => ['integer'],
            ...$this->routeIs('membres-equipe.modifier-lot') ? [
                'equipe_accueil_id' => ['sometimes', 'nullable', 'integer', Rule::exists('equipes_accueil', 'id')],
                'fonction' => ['sometimes', 'required', Rule::enum(FonctionMembre::class)->except([FonctionMembre::Responsable])],
                'titre' => ['sometimes', 'required', 'string', 'max:120'],
            ] : [],
            ...$this->routeIs('membres-equipe.changer-equipe') ? [
                'equipe_accueil_id' => ['present', 'nullable', 'integer', Rule::exists('equipes_accueil', 'id')],
            ] : [],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->routeIs('membres-equipe.modifier-lot') && ! $this->hasAny(self::MODIFIABLES)) {
                $validator->errors()->add('ids', 'Choisissez au moins une information à modifier.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.required' => 'Cochez au moins une personne.',
            'ids.min' => 'Cochez au moins une personne.',
            'ids.max' => 'Pas plus de 300 personnes à la fois.',
            'equipe_accueil_id.present' => "Choisissez l'équipe d'accueil.",
            'equipe_accueil_id.exists' => "Cette équipe d'accueil n'existe plus.",
            'fonction.*' => 'Choisissez encadrant ou membre : le responsable se choisit personne par personne.',
            'titre.max' => 'Le grade ne doit pas dépasser 120 caractères.',
        ];
    }

    /**
     * @return Builder<MembreEquipe>
     */
    public function selection(): Builder
    {
        return MembreEquipe::query()->whereIn('id', $this->validated('ids'))->orderBy('nom');
    }

    /**
     * @return array<string, mixed>
     */
    public function modifications(): array
    {
        return Arr::only($this->validated(), self::MODIFIABLES);
    }
}
