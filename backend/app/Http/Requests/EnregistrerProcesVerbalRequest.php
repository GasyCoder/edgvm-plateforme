<?php

namespace App\Http\Requests;

use App\Enums\AvisEvaluation;
use App\Enums\ModaliteAudition;
use App\Enums\VersionFicheEvaluation;
use App\Models\ProcesVerbal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Saisie du PV d'un passage, d'après la fiche d'évaluation signée. En PATCH (enregistrement automatique), seuls les champs envoyés sont vérifiés.
 */
class EnregistrerProcesVerbalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', ProcesVerbal::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $avis = Rule::enum(AvisEvaluation::class);

        $regles = [
            'passage_id' => ['nullable', 'integer'],
            'cle' => ['nullable', 'uuid'],
            'version' => ['required', Rule::enum(VersionFicheEvaluation::class)],
            'avis_rapport' => ['nullable', $avis],
            'remarques_rapport' => ['nullable', 'string', 'max:3000'],
            'credits_accordes' => ['nullable', 'integer', 'min:0', 'max:'.ProcesVerbal::CREDITS_MAX],
            'articles_publies' => ['nullable', 'integer', 'min:0', 'max:50'],
            'avis_document' => ['nullable', $avis],
            'remarques_ecole' => ['nullable', 'string', 'max:3000'],
            'formations_suivies' => ['nullable', 'integer', 'min:0', 'max:50'],
            'avis_comite' => ['required', $avis],
            'remarques_generales' => ['nullable', 'string', 'max:3000'],
            'observation_comite' => ['nullable', 'string', 'max:3000'],
            'derogation_a_deposer' => ['boolean'],
            'admis' => ['nullable', 'boolean'],
            'ajourne' => ['boolean'],
            'decision_texte' => ['nullable', 'string', 'max:255'],
            'modalite_audition' => ['nullable', Rule::enum(ModaliteAudition::class)],
            'evalue_le' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];

        return $this->isMethod('PATCH') ? array_map(fn (array $regle): array => ['sometimes', ...$regle], $regles) : $regles;
    }

    /**
     * Champs du PV vérifiés, sans ce qui ne sert qu'à le rattacher ou à reconnaître un envoi refait.
     *
     * @return array<string, mixed>
     */
    public function champs(): array
    {
        return $this->safe()->except(['passage_id', 'cle']);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'avis_comite.required' => "Cochez l'avis du comité de suivi.",
            'admis.boolean' => 'Admis : oui ou non.',
            'modalite_audition.enum' => 'Choisissez « PRESENTIEL » ou « VISIOCONFÉRENCE ».',
            'decision_texte.max' => 'La décision tient en 255 caractères au plus.',
            'credits_accordes.max' => 'Les crédits accordés ne dépassent pas '.ProcesVerbal::CREDITS_MAX.'.',
            'evalue_le.before_or_equal' => "La date de l'évaluation ne peut pas être dans le futur.",
            'evalue_le.required' => "Indiquez la date de l'évaluation.",
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'version' => 'version de la fiche',
            'avis_rapport' => 'avis sur le rapport',
            'remarques_rapport' => 'remarques',
            'credits_accordes' => 'crédits accordés',
            'articles_publies' => 'articles publiés',
            'avis_document' => 'avis sur le document',
            'remarques_ecole' => "remarques de l'École doctorale",
            'formations_suivies' => 'formations suivies',
            'avis_comite' => 'avis du comité',
            'remarques_generales' => 'remarques générales',
            'observation_comite' => 'observation',
            'evalue_le' => "date de l'évaluation",
        ];
    }
}
