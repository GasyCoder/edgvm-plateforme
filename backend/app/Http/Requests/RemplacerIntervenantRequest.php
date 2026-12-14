<?php

namespace App\Http\Requests;

use App\Models\Passage;
use App\Models\Seance;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Remplace un modérateur (ou un membre du jury) par une autre personne connue, sur un ou plusieurs passages de la séance
 * où il intervient.
 */
class RemplacerIntervenantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->seance());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'ancien' => ['required', 'integer', Rule::exists('membres_equipe', 'id')],
            'membre' => ['required', 'integer', 'different:ancien', Rule::exists('membres_equipe', 'id')],
            'passages' => ['required', 'array', 'min:1', 'max:100'],
            'passages.*' => ['integer', 'distinct', Rule::exists('passages', 'id')->where('seance_id', $this->seance()->id), $this->intervientSur(...)],
        ];
    }

    /**
     * La personne remplacée doit intervenir sur chaque passage choisi.
     */
    private function intervientSur(string $attribut, mixed $passage, Closure $echec): void
    {
        $present = Passage::query()->whereKey($passage)->whereRelation('intervenants', 'membres_equipe.id', $this->integer('ancien'))->exists();

        if (! $present) {
            $echec('Cette personne n\'intervient plus sur ce passage : la page est rechargée.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'membre.required' => 'Choisissez la personne qui le remplace.',
            'membre.different' => 'Choisissez une autre personne.',
            'passages.required' => 'Choisissez au moins un passage.',
            'passages.min' => 'Choisissez au moins un passage.',
            'passages.*.exists' => 'Ce passage n\'est plus dans la séance (retiré entre-temps) : la page est rechargée.',
        ];
    }

    public function seance(): Seance
    {
        return $this->route('seance');
    }
}
