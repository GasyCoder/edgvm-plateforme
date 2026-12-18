<?php

namespace App\Http\Requests;

use App\Models\ProcesVerbal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Essai du résultat d'une évaluation, à relire par la scolarité : jamais à l'adresse du doctorant, qui ne doit rien recevoir.
 */
class EssaiEvaluationRequest extends FormRequest
{
    private ?ProcesVerbal $pv = null;

    public function authorize(): bool
    {
        return $this->user()->can('create', ProcesVerbal::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'id' => ['required', 'integer', 'exists:proces_verbaux,id'],
            'adresse' => ['required', 'email', 'max:190'],
            'message' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->adresse() === mb_strtolower((string) $this->pv()->doctorant->user?->email)) {
                $validator->errors()->add('adresse', 'C\'est l\'adresse du doctorant : écrivez la vôtre.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id.required' => 'Choisissez une évaluation.',
            'id.exists' => 'Évaluation introuvable.',
            'adresse.required' => 'Écrivez l\'adresse où recevoir l\'essai.',
            'adresse.email' => 'Adresse e-mail non valide.',
            'adresse.max' => 'Adresse e-mail trop longue.',
            'message.max' => 'Message trop long (1 000 caractères au plus).',
        ];
    }

    public function adresse(): string
    {
        return mb_strtolower(trim((string) $this->input('adresse')));
    }

    public function pv(): ProcesVerbal
    {
        return $this->pv ??= ProcesVerbal::query()->with(['doctorant.user', 'doctorant.equipeAccueil', 'passage.seance'])->findOrFail($this->integer('id'));
    }
}
