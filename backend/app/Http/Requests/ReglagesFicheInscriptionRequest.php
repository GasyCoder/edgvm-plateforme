<?php

namespace App\Http\Requests;

use App\Models\DocumentEcole;
use App\Support\FicheInscription;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Contenu de la fiche d'inscription : pièces à fournir, droits des étrangers, fiche proposée ou non aux doctorants.
 * Seuls les champs envoyés changent ; une liste de pièces vide reprend celle du modèle de l'École.
 */
class ReglagesFicheInscriptionRequest extends FormRequest
{
    /** Au-delà, la deuxième page de la fiche déborderait */
    public const PIECES_MAX = 20;

    public function authorize(): bool
    {
        return $this->user()->can('create', DocumentEcole::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'visible' => ['sometimes', 'boolean'],
            'droits_etrangers' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000000'],
            'pieces_premiere' => ['sometimes', 'array', 'max:'.self::PIECES_MAX],
            'pieces_reinscription' => ['sometimes', 'array', 'max:'.self::PIECES_MAX],
            'pieces_premiere.*' => ['nullable', 'string', 'max:120'],
            'pieces_reinscription.*' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * Valeurs à enregistrer, en texte.
     *
     * @return array<string, string>
     */
    public function valeurs(): array
    {
        return collect($this->validated())->map(fn (mixed $valeur): string => match (true) {
            is_array($valeur) => implode("\n", FicheInscription::lignes(implode("\n", $valeur))),
            is_bool($valeur) => $valeur ? '1' : '0',
            default => (string) $valeur,
        })->all();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'droits_etrangers.required' => 'Indiquez le montant.',
            'droits_etrangers.integer' => 'Un montant en ariary, sans virgule.',
            'pieces_premiere.max' => self::PIECES_MAX.' pièces au plus, pour que la fiche tienne sur deux pages.',
            'pieces_reinscription.max' => self::PIECES_MAX.' pièces au plus, pour que la fiche tienne sur deux pages.',
            'pieces_premiere.*.max' => 'Une pièce tient en 120 caractères au plus.',
            'pieces_reinscription.*.max' => 'Une pièce tient en 120 caractères au plus.',
        ];
    }
}
