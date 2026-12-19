<?php

namespace App\Http\Requests;

use App\Enums\NiveauDoctorat;
use App\Enums\StatutDoctorant;
use App\Models\Doctorant;
use App\Support\Pays;
use App\Support\Telephone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création et modification d'un dossier doctorant (avec son compte et, à la création, sa première inscription).
 */
class DoctorantRequest extends FormRequest
{
    public function authorize(): bool
    {
        $doctorant = $this->route('doctorant');

        return $doctorant instanceof Doctorant
            ? $this->user()->can('update', $doctorant)
            : $this->user()->can('create', Doctorant::class);
    }

    protected function prepareForValidation(): void
    {
        $valeurs = [
            'telephone' => Telephone::normaliser($this->input('telephone')),
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'nom' => is_string($this->input('nom')) ? trim($this->input('nom')) : $this->input('nom'),
            'reference_dossier' => is_string($this->input('reference_dossier')) ? Doctorant::normaliserReference($this->input('reference_dossier')) : $this->input('reference_dossier'),
        ];

        $this->merge($this->estPartielle() ? array_filter($valeurs, fn (string $champ): bool => $this->exists($champ), ARRAY_FILTER_USE_KEY) : $valeurs);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $doctorant = $this->route('doctorant');
        $regles = self::regles($doctorant instanceof Doctorant ? $doctorant : null);
        $etape = $this->input('etape');

        if ($this->estPartielle()) {
            return collect($regles)->filter(fn (array $regle, string $champ) => $this->exists(strtok($champ, '.')))->all();
        }

        if (is_string($etape) && isset(self::ETAPES[$etape])) {
            return collect($regles)
                ->filter(fn (array $regle, string $champ) => in_array(strtok($champ, '.'), self::ETAPES[$etape], true))
                ->all();
        }

        return $regles;
    }

    /**
     * Étapes de l'assistant (création et modification) : « etape » ne vérifie que les champs de l'étape, sans rien enregistrer.
     */
    public const ETAPES = [
        'identite' => ['nom', 'prenoms', 'genre', 'date_naissance', 'lieu_naissance', 'pays', 'nationalite', 'numero_piece', 'nom_mere', 'piece_delivree_le', 'piece_delivree_a', 'bac_annee', 'bac_serie', 'diplome', 'universite_diplome', 'adresse'],
        'contact' => ['email', 'telephone', 'envoyer_invitation'],
        'these' => ['equipe_accueil_id', 'sujet_these', 'directeur_these', 'co_directeur', 'co_encadrant'],
        'inscription' => ['inscription', 'matricule', 'reference_dossier', 'statut', 'est_boursier', 'est_retardataire', 'taux_bourse', 'bourse_demandee_le', 'bourse_reference', 'visible_annuaire', 'observation'],
    ];

    /**
     * Enregistrement automatique d'un dossier (PATCH) : seuls les champs envoyés sont vérifiés et modifiés, les autres ne bougent pas.
     */
    public function estPartielle(): bool
    {
        return $this->isMethod('PATCH');
    }

    public function estVerificationEtape(): bool
    {
        return ! $this->estPartielle() && is_string($this->input('etape')) && isset(self::ETAPES[$this->input('etape')]);
    }

    /**
     * Règles partagées par le formulaire et l'import (création si $doctorant est null).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function regles(?Doctorant $doctorant = null): array
    {
        $creation = $doctorant === null;

        return [
            'nom' => ['required', 'string', 'max:120'],
            'prenoms' => ['nullable', 'string', 'max:160'],
            'genre' => ['nullable', Rule::in(['M', 'F'])],
            'date_naissance' => ['nullable', 'date', 'before:-15 years'],
            'lieu_naissance' => ['nullable', 'string', 'max:120'],
            'pays' => ['nullable', Rule::in(array_keys(Pays::LISTE))],
            'nationalite' => ['nullable', 'string', 'max:60'],
            'numero_piece' => ['nullable', 'string', 'max:40'],
            'nom_mere' => ['nullable', 'string', 'max:190'],
            'piece_delivree_le' => ['nullable', 'date', 'before_or_equal:today'],
            'piece_delivree_a' => ['nullable', 'string', 'max:120'],
            'bac_annee' => ['nullable', 'integer', 'between:1950,'.now()->year],
            'bac_serie' => ['nullable', 'string', 'max:40'],
            'diplome' => ['nullable', 'string', 'max:190'],
            'universite_diplome' => ['nullable', 'string', 'max:190'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($doctorant?->user_id)],
            'telephone' => ['nullable', 'string', 'regex:'.Telephone::FORMAT],
            'matricule' => [$creation ? 'nullable' : 'filled', 'string', 'max:30', Rule::unique('doctorants', 'matricule')->ignore($doctorant?->id)],
            'reference_dossier' => ['nullable', 'string', 'max:20', Rule::unique('doctorants', 'reference_dossier')->ignore($doctorant?->id)],
            'equipe_accueil_id' => ['required', 'integer', Rule::exists('equipes_accueil', 'id')],
            'sujet_these' => ['nullable', 'string', 'max:500'],
            'directeur_these' => ['nullable', 'string', 'max:190'],
            'co_directeur' => ['nullable', 'string', 'max:190'],
            'co_encadrant' => ['nullable', 'string', 'max:190'],
            'statut' => [$creation ? 'nullable' : 'required', Rule::enum(StatutDoctorant::class)],
            'est_boursier' => ['boolean'],
            'est_retardataire' => ['boolean'],
            'taux_bourse' => ['nullable', 'integer', 'between:0,100'],
            'bourse_demandee_le' => ['nullable', 'date', 'before_or_equal:today'],
            'bourse_reference' => ['nullable', 'string', 'max:60'],
            'visible_annuaire' => ['boolean'],
            'observation' => ['nullable', 'string', 'max:2000'],
            'envoyer_invitation' => ['boolean'],

            'inscription' => [$creation ? 'nullable' : 'prohibited', 'array'],
            'inscription.annee_universitaire_id' => ['required_with:inscription', 'integer', Rule::exists('annees_universitaires', 'id')],
            'inscription.niveau' => ['required_with:inscription', Rule::enum(NiveauDoctorat::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::messagesValidation();
    }

    /**
     * @return array<string, string>
     */
    public static function messagesValidation(): array
    {
        return [
            'email.unique' => 'Cette adresse e-mail est déjà utilisée par un autre compte.',
            'matricule.unique' => 'Ce matricule est déjà attribué.',
            'reference_dossier.unique' => 'Cette référence est déjà celle d\'un autre dossier.',
            'telephone.regex' => 'Numéro de téléphone non reconnu. Exemple : 034 12 345 67.',
            'date_naissance.before' => 'La date de naissance semble incorrecte.',
            'equipe_accueil_id.required' => "Choisissez l'équipe d'accueil.",
            'est_boursier.boolean' => 'Boursier : indiquez « Oui » ou « Non ».',
            'est_retardataire.boolean' => 'Retardataire : indiquez « Oui » ou « Non ».',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return self::nomsDesChamps();
    }

    /**
     * @return array<string, string>
     */
    public static function nomsDesChamps(): array
    {
        return [
            'prenoms' => 'prénoms',
            'date_naissance' => 'date de naissance',
            'lieu_naissance' => 'lieu de naissance',
            'nationalite' => 'nationalité',
            'numero_piece' => "numéro de pièce d'identité",
            'email' => 'adresse e-mail',
            'telephone' => 'téléphone',
            'equipe_accueil_id' => "équipe d'accueil",
            'sujet_these' => 'sujet de thèse',
            'directeur_these' => 'directeur de thèse',
            'co_directeur' => 'co-directeur',
            'co_encadrant' => 'co-encadrant',
            'est_boursier' => 'boursier',
            'est_retardataire' => 'retardataire',
            'nom_mere' => 'nom et prénom de la mère',
            'piece_delivree_le' => 'date de délivrance',
            'piece_delivree_a' => 'lieu de délivrance',
            'bac_annee' => "année d'obtention du bac",
            'bac_serie' => 'série du bac',
            'diplome' => 'diplôme',
            'reference_dossier' => 'référence du dossier',
            'universite_diplome' => 'université de délivrance',
            'taux_bourse' => 'taux de bourse',
            'bourse_demandee_le' => 'date de la demande de bourse',
            'bourse_reference' => 'référence de la demande de bourse',
            'inscription.annee_universitaire_id' => 'année universitaire',
            'inscription.niveau' => 'niveau',
        ];
    }
}
