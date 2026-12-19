<?php

namespace App\Http\Requests;

use App\Enums\FonctionMembre;
use App\Models\EquipeAccueil;
use App\Models\MembreEquipe;
use App\Support\Telephone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Membre d'équipe : responsable, encadrant ou membre d'une équipe, ou personne extérieure (sans équipe).
 * Depuis la fiche d'une équipe (`equipes/{equipe}/membres`), l'équipe est celle de la fiche.
 * Une adresse e-mail ne désigne qu'une personne : c'est elle qui évite les doublons à l'import.
 */
class MembreEquipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $membre = $this->route('membre');

        return $membre instanceof MembreEquipe ? $this->user()->can('update', $membre) : $this->user()->can('create', MembreEquipe::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(collect(['nom', 'titre', 'specialite', 'etablissement', 'adresse'])
            ->filter(fn (string $champ) => is_string($this->input($champ)))
            ->mapWithKeys(fn (string $champ) => [$champ => Str::squish($this->input($champ)) ?: null])
            ->all());

        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email'))) ?: null]);
        }

        $equipe = $this->route('equipe');
        if ($equipe instanceof EquipeAccueil) {
            $this->merge(['equipe_accueil_id' => $equipe->id]);
        }

        if ($this->has('telephone')) {
            $this->merge(['telephone' => Telephone::normaliser($this->input('telephone'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'equipe_accueil_id' => ['nullable', 'integer', Rule::exists('equipes_accueil', 'id')],
            'nom' => ['required', 'string', 'max:255'],
            'titre' => ['nullable', 'string', 'max:120'],
            'fonction' => ['required', Rule::enum(FonctionMembre::class)],
            'specialite' => ['nullable', 'string', 'max:255'],
            'etablissement' => ['nullable', 'string', 'max:255'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('membres_equipe', 'email')->ignore($this->route('membre'))],
            'telephone' => ['nullable', 'string', 'regex:'.Telephone::FORMAT],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nom.required' => 'Indiquez le nom de la personne.',
            'fonction.required' => 'Choisissez la fonction dans l\'équipe.',
            'email.email' => 'Adresse e-mail non valide.',
            'email.unique' => 'Cette adresse e-mail est déjà celle d\'un autre membre d\'équipe.',
            'equipe_accueil_id.exists' => 'Équipe d\'accueil inconnue.',
            'telephone.regex' => 'Numéro de téléphone non reconnu. Exemple : 034 12 345 67.',
        ];
    }
}
