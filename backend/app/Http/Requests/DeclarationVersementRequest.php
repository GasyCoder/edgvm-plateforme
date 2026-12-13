<?php

namespace App\Http\Requests;

use App\Enums\ModePaiement;
use App\Enums\StatutDeclaration;
use App\Models\DeclarationVersement;
use App\Models\FraisDoctorant;
use App\Models\Paiement;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Versement déclaré par le doctorant : frais réglés (les siens, encore dus) ou autre motif, montant, date, numéros du reçu
 * et photo ou scan. « remplace » : correction d'une déclaration refusée, dont le reçu est repris s'il n'en joint pas un autre.
 */
class DeclarationVersementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', DeclarationVersement::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(collect(['numero_recu', 'reference', 'nom_payeur', 'autre_motif', 'message'])
            ->filter(fn (string $champ) => is_string($this->input($champ)))
            ->mapWithKeys(fn (string $champ) => [$champ => trim($this->input($champ)) ?: null])->all());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $doctorant = $this->user()->doctorant->id;

        return [
            'frais' => ['required_without:autre_motif', 'nullable', 'array', 'max:20'],
            'frais.*' => ['integer', 'distinct', Rule::exists('frais_doctorants', 'id')->where(fn (Builder $q) => $q->where('doctorant_id', $doctorant)->whereNull('annule_le')->whereColumn('montant_paye', '<', 'montant'))],
            'autre_motif' => ['nullable', 'string', 'max:190'],
            'montant' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'date_versement' => ['required', 'date', 'before_or_equal:today', 'after:-3 years'],
            'mode' => ['required', Rule::enum(ModePaiement::class)->only(DeclarationVersement::MODES)],
            'numero_recu' => [Rule::requiredIf(fn () => $this->input('mode') === ModePaiement::Virement->value), 'nullable', 'string', 'max:50'],
            'reference' => ['required', 'string', 'max:50'],
            'nom_payeur' => ['required', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:500'],
            'remplace' => ['nullable', 'integer', Rule::exists('declarations_versements', 'id')->where('doctorant_id', $doctorant)->where('statut', StatutDeclaration::Refusee->value)],
            'justificatif' => ['required_without:remplace', 'nullable', 'file', 'mimes:'.implode(',', Paiement::EXTENSIONS_JUSTIFICATIF), 'max:10240'],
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

            $siennes = DeclarationVersement::query()->where('doctorant_id', $this->user()->doctorant->id);

            if ((clone $siennes)->enAttente()->count() >= DeclarationVersement::EN_ATTENTE_MAX) {
                $validator->errors()->add('justificatif', 'Vous avez déjà '.DeclarationVersement::EN_ATTENTE_MAX.' versements en cours de vérification : attendez la réponse de la scolarité.');

                return;
            }

            $cle = $this->filled('numero_recu') ? 'numero_recu' : 'reference';
            if ((clone $siennes)->whereIn('statut', [StatutDeclaration::EnAttente, StatutDeclaration::Validee])->where($cle, $this->input($cle))->exists()) {
                $validator->errors()->add($cle, 'Vous avez déjà envoyé ce versement.');

                return;
            }

            $reste = $this->fraisChoisis()->sum(fn (FraisDoctorant $frais) => $frais->reste());
            if (! $this->filled('autre_motif') && $this->integer('montant') > $reste) {
                $validator->errors()->add('montant', 'Il ne reste que '.number_format($reste, 0, ',', ' ').' Ar à payer pour ce choix. Vérifiez le montant, ou cochez aussi les autres frais payés.');
            }
        }];
    }

    /**
     * @return Collection<int, FraisDoctorant>
     */
    public function fraisChoisis(): Collection
    {
        return FraisDoctorant::query()->where('doctorant_id', $this->user()->doctorant->id)->whereIn('id', (array) $this->input('frais', []))->orderBy('echeance')->orderBy('id')->get();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'frais.required_without' => 'Indiquez ce que vous avez payé.',
            'frais.*.exists' => 'Un des frais choisis est déjà réglé. Rechargez la page.',
            'montant.required' => 'Indiquez le montant versé.',
            'montant.min' => 'Indiquez le montant versé.',
            'date_versement.required' => 'Indiquez la date du versement.',
            'date_versement.before_or_equal' => 'La date du versement ne peut pas être dans le futur.',
            'date_versement.after' => 'Vérifiez la date du versement.',
            'mode.enum' => 'Choisissez le moyen de paiement.',
            'numero_recu.required' => 'Indiquez le numéro du reçu.',
            'reference.required' => 'Indiquez la référence du paiement.',
            'nom_payeur.required' => 'Indiquez le nom inscrit sur le reçu.',
            'remplace.exists' => 'Ce versement ne peut plus être corrigé. Rechargez la page.',
            'justificatif.required_without' => 'Joignez la photo ou le scan du reçu.',
            'justificatif.mimes' => 'Le reçu doit être une photo (JPG, PNG, WEBP) ou un PDF.',
            'justificatif.max' => 'Le reçu ne doit pas dépasser 10 Mo.',
            'justificatif.uploaded' => "Le reçu n'a pas pu être envoyé (il dépasse peut-être 10 Mo).",
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['autre_motif' => 'autre motif', 'date_versement' => 'date du versement', 'mode' => 'moyen de paiement', 'numero_recu' => 'numéro du reçu', 'reference' => 'référence', 'nom_payeur' => 'nom du payeur', 'justificatif' => 'reçu'];
    }
}
