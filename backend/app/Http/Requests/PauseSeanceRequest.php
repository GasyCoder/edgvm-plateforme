<?php

namespace App\Http\Requests;

use App\Models\Passage;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pause après un passage : sa durée en minutes (0 la retire) et son nom (« Pause café », « Déjeuner »).
 */
class PauseSeanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->passage()->seance);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('libelle'))) {
            $this->merge(['libelle' => trim($this->input('libelle')) ?: null]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'duree' => ['required', 'integer', 'min:0', 'max:240'],
            'libelle' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'duree.required' => 'Indiquez la durée de la pause.',
            'duree.*' => 'Une pause de 0 à 240 minutes.',
            'libelle.max' => 'Un nom court, 60 caractères au plus.',
        ];
    }

    public function passage(): Passage
    {
        return $this->route('passage');
    }
}
