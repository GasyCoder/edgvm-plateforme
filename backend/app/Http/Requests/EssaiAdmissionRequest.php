<?php

namespace App\Http\Requests;

use App\Models\Doctorant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Essai de l'e-mail d'admission, à relire par la scolarité : jamais à l'adresse du candidat, qui ne doit rien recevoir.
 */
class EssaiAdmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->candidat());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['adresse' => ['required', 'email', 'max:190']];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->adresse() === mb_strtolower((string) $this->candidat()->user?->email)) {
                $validator->errors()->add('adresse', 'C\'est l\'adresse du candidat : écrivez la vôtre.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'adresse.required' => 'Écrivez l\'adresse où recevoir l\'essai.',
            'adresse.email' => 'Adresse e-mail non valide.',
            'adresse.max' => 'Adresse e-mail trop longue.',
        ];
    }

    public function adresse(): string
    {
        return mb_strtolower(trim((string) $this->input('adresse')));
    }

    public function candidat(): Doctorant
    {
        return $this->route('doctorant');
    }
}
