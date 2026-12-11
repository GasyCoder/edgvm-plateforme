<?php

namespace App\Http\Requests;

use App\Enums\RoleIntervenant;
use App\Models\Seance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Modérateurs ou jury pour un ou plusieurs passages : des personnes déjà connues (`membres`)
 * et, au besoin, une personne saisie librement (`nouveau`), ajoutée aux membres d'équipe (avec ou sans équipe d'accueil).
 */
class AffecterIntervenantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->seance());
    }

    protected function prepareForValidation(): void
    {
        $nouveau = $this->input('nouveau');

        if (! is_array($nouveau)) {
            return;
        }

        foreach (['titre', 'nom'] as $champ) {
            if (is_string($nouveau[$champ] ?? null)) {
                $nouveau[$champ] = Str::squish($nouveau[$champ]) ?: null;
            }
        }

        if (is_string($nouveau['email'] ?? null)) {
            $nouveau['email'] = mb_strtolower(trim($nouveau['email'])) ?: null;
        }

        $this->merge(['nouveau' => $nouveau]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'passages' => ['required', 'array', 'min:1'],
            'passages.*' => ['integer', Rule::exists('passages', 'id')->where('seance_id', $this->seance()->id)],
            'membres' => ['nullable', 'array', 'max:20', 'required_without:nouveau'],
            'membres.*' => ['integer', 'distinct', Rule::exists('membres_equipe', 'id')],
            'nouveau' => ['nullable', 'array'],
            'nouveau.titre' => ['required_with:nouveau', 'string', 'max:120'],
            'nouveau.nom' => ['required_with:nouveau', 'string', 'max:255'],
            'nouveau.email' => ['required_with:nouveau', 'email', 'max:190'],
            'nouveau.equipe_accueil_id' => ['nullable', 'integer', Rule::exists('equipes_accueil', 'id')],
            'role' => ['required', Rule::in(array_map(fn (RoleIntervenant $role) => $role->value, RoleIntervenant::pour($this->seance()->type)))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'passages.required' => 'Choisissez au moins un passage.',
            'passages.*.exists' => 'Ce passage n\'est plus dans la séance (retiré entre-temps) : la page est rechargée.',
            'role.in' => 'Rôle non prévu pour ce type de séance.',
            'membres.required_without' => 'Choisissez au moins une personne.',
            'nouveau.titre.required_with' => 'Choisissez le grade.',
            'nouveau.nom.required_with' => 'Indiquez le nom complet.',
            'nouveau.email.required_with' => 'Indiquez l\'adresse e-mail.',
            'nouveau.email.email' => 'Adresse e-mail non valide.',
            'nouveau.equipe_accueil_id.exists' => 'Équipe d\'accueil inconnue.',
        ];
    }

    public function seance(): Seance
    {
        return $this->route('seance');
    }
}
