<?php

namespace App\Http\Requests;

use App\Models\Passage;
use App\Models\Seance;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Envoi du programme d'une séance à une adresse saisie ; `passage` quand il est envoyé depuis le passage d'un doctorant.
 */
class EnvoyerProgrammeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->seance());
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, array<int, ValidationRule|Rule|string|object>>
     */
    public function rules(): array
    {
        return [
            'email' => ['bail', 'required', 'string', 'email', 'max:190'],
            'passage' => ['nullable', 'integer', Rule::exists('passages', 'id')->where('seance_id', $this->seance()->id)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Saisissez une adresse e-mail.',
            'email.*' => 'Adresse e-mail incorrecte.',
            'passage.*' => 'Ce passage n\'est plus dans la séance.',
        ];
    }

    public function seance(): Seance
    {
        return $this->route('seance');
    }

    public function passage(): ?Passage
    {
        return $this->validated('passage') ? $this->seance()->passages()->find($this->validated('passage')) : null;
    }
}
