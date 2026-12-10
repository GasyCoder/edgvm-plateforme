<?php

namespace App\Http\Requests;

use App\Models\Doctorant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Composition de la commission de lecture : personnes du répertoire (`membres`, liste complète)
 * et, au besoin, une personne saisie librement (`nouveau`), ajoutée aux membres d'équipe.
 */
class CommissionLectureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->doctorant());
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
            'membres' => ['present', 'array', 'max:10'],
            'membres.*' => ['integer', 'distinct', Rule::exists('membres_equipe', 'id')],
            'nouveau' => ['nullable', 'array'],
            'nouveau.titre' => ['required_with:nouveau', 'string', 'max:120'],
            'nouveau.nom' => ['required_with:nouveau', 'string', 'max:255'],
            'nouveau.email' => ['required_with:nouveau', 'email', 'max:190'],
            'nouveau.equipe_accueil_id' => ['nullable', 'integer', Rule::exists('equipes_accueil', 'id')],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->doctorant()->parcoursTheseOuvert()) {
                $validator->errors()->add('parcours', 'Le parcours de la thèse s\'ouvre à partir du D3.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'membres.present' => 'Choisissez les membres de la commission.',
            'membres.max' => 'Dix membres au plus.',
            'membres.*.exists' => 'Personne inconnue.',
            'nouveau.titre.required_with' => 'Choisissez le grade.',
            'nouveau.nom.required_with' => 'Indiquez le nom complet.',
            'nouveau.email.required_with' => 'Indiquez l\'adresse e-mail.',
            'nouveau.email.email' => 'Adresse e-mail non valide.',
            'nouveau.equipe_accueil_id.exists' => 'Équipe d\'accueil inconnue.',
        ];
    }

    public function doctorant(): Doctorant
    {
        return $this->route('doctorant');
    }
}
