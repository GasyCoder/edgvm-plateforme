<?php

namespace App\Http\Requests;

use App\Enums\AvisEvaluation;
use App\Enums\DecisionCandidature;
use App\Enums\ModaliteAudition;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Enregistrement automatique de l'évaluation d'un candidat : seuls les champs envoyés sont vérifiés et changés.
 */
class CompleterDecisionCandidatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('passage')->seance) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'decision' => ['sometimes', 'nullable', Rule::enum(DecisionCandidature::class)],
            'avis_projet' => ['sometimes', 'nullable', Rule::enum(AvisEvaluation::class)->except(AvisEvaluation::Ajourne)],
            'remarques_projet' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'modalite_audition' => ['sometimes', 'nullable', Rule::enum(ModaliteAudition::class)],
            'observation' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'decision.enum' => 'Choisissez « Admis », « Ajourné » ou « Non admis ».',
            'avis_projet.enum' => 'Choisissez « Validé », « Non validé » ou « Validé sous réserve ».',
            'modalite_audition.enum' => 'Choisissez « PRESENTIEL » ou « VISIOCONFÉRENCE ».',
            'remarques_projet.max' => 'Les remarques ne doivent pas dépasser 2000 caractères.',
            'observation.max' => 'Les remarques ne doivent pas dépasser 2000 caractères.',
        ];
    }
}
