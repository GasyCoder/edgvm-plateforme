<?php

namespace App\Http\Requests;

use App\Enums\FormatDemande;
use App\Models\Acte;
use App\Models\DemandeDocument;
use App\Models\ModeleActe;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Demande d'un document par le doctorant : un modèle d'acte actif ou un intitulé libre, le format, les exemplaires.
 * Refusée si une demande du même document et du même format est déjà en cours, ou si le PDF est déjà disponible.
 */
class DemandeDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', DemandeDocument::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'modele_acte_id' => ['nullable', 'integer', Rule::exists('modeles_actes', 'id')->where('actif', true), Rule::notIn(ModeleActe::query()->whereIn('code', ModeleActe::RESERVES_ECOLE)->pluck('id'))],
            'libelle_libre' => ['required_without:modele_acte_id', 'nullable', 'string', 'max:190'],
            'format' => ['required', Rule::enum(FormatDemande::class)],
            'exemplaires' => ['nullable', 'integer', 'min:1', 'max:'.DemandeDocument::EXEMPLAIRES_MAX],
            'message' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (! $this->filled('modele_acte_id')) {
                if ($this->input('format') !== FormatDemande::Papier->value) {
                    $validator->errors()->add('format', 'Un autre document se demande en original papier : la plateforme ne le produit pas.');
                }

                return;
            }

            $doctorant = $this->user()->doctorant;
            $modele = $this->integer('modele_acte_id');

            $enCours = DemandeDocument::query()->ouvertes()
                ->where('doctorant_id', $doctorant->id)->where('modele_acte_id', $modele)->where('format', $this->input('format'))->exists();
            if ($enCours) {
                $validator->errors()->add('modele_acte_id', 'Une demande de ce document est déjà en cours.');

                return;
            }

            $disponible = $this->input('format') === FormatDemande::Pdf->value
                && Acte::query()->where('doctorant_id', $doctorant->id)->where('modele_acte_id', $modele)->whereNull('annule_le')->exists();
            if ($disponible) {
                $validator->errors()->add('modele_acte_id', 'Ce document est déjà disponible : téléchargez-le dans vos actes.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'modele_acte_id.exists' => 'Document inconnu.',
            'modele_acte_id.not_in' => 'Document inconnu.',
            'libelle_libre.required_without' => 'Choisissez un document ou indiquez lequel.',
            'format.required' => 'Choisissez la version souhaitée.',
            'exemplaires.max' => 'Cinq exemplaires au plus.',
            'message.max' => 'Message trop long (500 caractères au plus).',
        ];
    }
}
