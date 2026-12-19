<?php

namespace App\Http\Requests;

use App\Support\Telephone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Personnalités extérieures du comité de suivi (liste complète, deux au plus, dans l'ordre) : une personne du répertoire (`id`)
 * ou une nouvelle (`nom`), avec les coordonnées que demande le formulaire de l'École.
 */
class ComiteSuiviRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('doctorant'));
    }

    protected function prepareForValidation(): void
    {
        $personnalites = $this->input('personnalites');

        if (! is_array($personnalites)) {
            return;
        }

        $this->merge(['personnalites' => array_map(function (mixed $personne): mixed {
            if (! is_array($personne)) {
                return $personne;
            }
            foreach (['nom', 'titre', 'etablissement', 'adresse', 'email', 'telephone'] as $champ) {
                if (is_string($personne[$champ] ?? null)) {
                    $personne[$champ] = Str::squish($personne[$champ]) ?: null;
                }
            }
            if (is_string($personne['email'] ?? null)) {
                $personne['email'] = mb_strtolower($personne['email']);
            }
            if (is_string($personne['telephone'] ?? null)) {
                $personne['telephone'] = Telephone::normaliser($personne['telephone']);
            }

            return $personne;
        }, $personnalites)]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'personnalites' => ['present', 'array', 'list', 'max:2'],
            'personnalites.*' => ['array'],
            'personnalites.*.id' => ['nullable', 'integer', Rule::exists('membres_equipe', 'id')],
            'personnalites.*.nom' => ['required_without:personnalites.*.id', 'nullable', 'string', 'max:255'],
            'personnalites.*.titre' => ['nullable', 'string', 'max:120'],
            'personnalites.*.etablissement' => ['nullable', 'string', 'max:255'],
            'personnalites.*.adresse' => ['nullable', 'string', 'max:255'],
            'personnalites.*.email' => ['nullable', 'email', 'max:190'],
            'personnalites.*.telephone' => ['nullable', 'string', 'regex:'.Telephone::FORMAT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'personnalites.present' => 'Indiquez les personnalités extérieures.',
            'personnalites.max' => 'Deux personnalités extérieures au plus.',
            'personnalites.*.id.exists' => 'Personne inconnue.',
            'personnalites.*.nom.required_without' => 'Indiquez le nom et les prénoms.',
            'personnalites.*.email.email' => 'Adresse e-mail non valide.',
            'personnalites.*.telephone.regex' => 'Numéro de téléphone non reconnu. Exemple : 034 12 345 67.',
        ];
    }
}
