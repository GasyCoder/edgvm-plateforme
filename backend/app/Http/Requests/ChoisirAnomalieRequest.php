<?php

namespace App\Http\Requests;

use App\Models\Anomalie;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Choix guidé : « dossier » ou « fichier » pour un écart d'orthographe, l'UUID d'un dossier pour une carte en double
 * ou une personne introuvable. La cohérence du choix avec le type d'anomalie est vérifiée par TraiterAnomalie.
 */
class ChoisirAnomalieRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('gerer', Anomalie::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'valeur' => ['required', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'valeur.required' => 'Faites un choix.',
        ];
    }
}
