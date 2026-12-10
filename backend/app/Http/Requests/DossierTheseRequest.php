<?php

namespace App\Http\Requests;

use App\Enums\CorrectionsThese;
use App\Models\Doctorant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Parcours de la thèse, saisi par la scolarité, dans l'ordre : dépôt du livre, commission de lecture
 * (corrections demandées), validation des corrections, dépôt du livre final. On n'envoie que les champs à changer ;
 * l'ordre des étapes est vérifié avec ce qui est déjà enregistré.
 */
class DossierTheseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->doctorant());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $date = ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'];

        return [
            'livre_depose_le' => $date,
            'lecture_le' => $date,
            'lecture_corrections' => ['sometimes', 'nullable', Rule::enum(CorrectionsThese::class)],
            'lecture_observation' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'corrections_validees_le' => $date,
            'livre_final_depose_le' => $date,
        ];
    }

    /**
     * Ordre des étapes, avec les valeurs déjà enregistrées pour les champs non envoyés.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (! $this->doctorant()->parcoursTheseOuvert()) {
                $validator->errors()->add('parcours', 'Le parcours de la thèse s\'ouvre à partir du D3.');

                return;
            }

            $d = $this->etatFinal();
            $avant = fn (?string $a, ?string $b): bool => $a !== null && $b !== null && $a < $b;

            if ($d['lecture_le'] !== null && $d['livre_depose_le'] === null) {
                $validator->errors()->add('lecture_le', 'Enregistrez d\'abord le dépôt du livre.');
            } elseif ($avant($d['lecture_le'], $d['livre_depose_le'])) {
                $validator->errors()->add('lecture_le', 'La commission de lecture ne peut pas précéder le dépôt du livre.');
            }

            if ($d['lecture_le'] !== null && $d['lecture_corrections'] === null) {
                $validator->errors()->add('lecture_corrections', 'Indiquez les corrections demandées par la commission.');
            }

            $avecCorrections = in_array($d['lecture_corrections'], [CorrectionsThese::Mineures->value, CorrectionsThese::Majeures->value], true);
            if ($d['corrections_validees_le'] !== null && ! $avecCorrections) {
                $validator->errors()->add('corrections_validees_le', 'Aucune correction demandée : rien à valider.');
            } elseif ($avant($d['corrections_validees_le'], $d['lecture_le'])) {
                $validator->errors()->add('corrections_validees_le', 'La validation ne peut pas précéder la commission de lecture.');
            }

            $correctionsFaites = $d['lecture_le'] !== null && (! $avecCorrections || $d['corrections_validees_le'] !== null);
            if ($d['livre_final_depose_le'] !== null && ! $correctionsFaites) {
                $validator->errors()->add('livre_final_depose_le', 'Le livre final se dépose après la commission de lecture et la validation des corrections.');
            } elseif ($avant($d['livre_final_depose_le'], $d['corrections_validees_le'] ?? $d['lecture_le'])) {
                $validator->errors()->add('livre_final_depose_le', 'Le livre final ne peut pas précéder la validation des corrections.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            '*.date_format' => 'Date non valide.',
            '*.before_or_equal' => 'La date ne peut pas être dans le futur.',
        ];
    }

    /**
     * Valeurs du dossier après enregistrement : celles envoyées, sinon celles déjà connues.
     *
     * @return array<string, ?string>
     */
    public function etatFinal(): array
    {
        $doctorant = $this->doctorant();
        $date = fn (string $champ): ?string => $this->has($champ) ? $this->input($champ) : ($doctorant->{$champ} instanceof \DateTimeInterface ? CarbonImmutable::instance($doctorant->{$champ})->toDateString() : null);

        return [
            'livre_depose_le' => $date('livre_depose_le'),
            'lecture_le' => $date('lecture_le'),
            'lecture_corrections' => $this->has('lecture_corrections') ? $this->input('lecture_corrections') : $doctorant->lecture_corrections?->value,
            'corrections_validees_le' => $date('corrections_validees_le'),
            'livre_final_depose_le' => $date('livre_final_depose_le'),
        ];
    }

    public function doctorant(): Doctorant
    {
        return $this->route('doctorant');
    }
}
