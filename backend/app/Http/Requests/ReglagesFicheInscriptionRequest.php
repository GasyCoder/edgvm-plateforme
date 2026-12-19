<?php

namespace App\Http\Requests;

use App\Models\DocumentEcole;
use App\Support\FicheInscription;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Contenu de la fiche d'inscription : pièces à fournir, fiche proposée ou non aux doctorants.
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
            'pieces_premiere' => ['sometimes', 'array', 'max:'.self::PIECES_MAX],
            'pieces_reinscription' => ['sometimes', 'array', 'max:'.self::PIECES_MAX],
            'pieces_premiere.*' => ['nullable', 'string', 'max:120'],
            'pieces_reinscription.*' => ['nullable', 'string', 'max:120'],
            'pieces_derogation' => ['sometimes', 'array'],
            'pieces_derogation.*' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * Une dérogation imprime les pièces de la réinscription et les siennes : leur total tient aussi sur la fiche.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $nombre = fn (string $type): int => count(is_array($saisies = $this->input("pieces_{$type}"))
                ? (array_filter($saisies, filled(...)) ?: FicheInscription::PIECES[$type])
                : FicheInscription::pieces($type));
            if ($validator->errors()->isEmpty() && $this->hasAny(['pieces_reinscription', 'pieces_derogation']) && $nombre('reinscription') + $nombre('derogation') > self::PIECES_MAX) {
                $validator->errors()->add('pieces_derogation', self::PIECES_MAX.' pièces au plus avec celles de la réinscription, pour que la fiche tienne sur deux pages.');
            }
        }];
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
            'pieces_premiere.max' => self::PIECES_MAX.' pièces au plus, pour que la fiche tienne sur deux pages.',
            'pieces_reinscription.max' => self::PIECES_MAX.' pièces au plus, pour que la fiche tienne sur deux pages.',
            'pieces_premiere.*.max' => 'Une pièce tient en 120 caractères au plus.',
            'pieces_reinscription.*.max' => 'Une pièce tient en 120 caractères au plus.',
            'pieces_derogation.*.max' => 'Une pièce tient en 120 caractères au plus.',
        ];
    }
}
