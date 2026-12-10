<?php

namespace App\Http\Requests;

use App\Models\Inscription;
use App\Models\PieceJointe;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Bascule en lot (sélection de la liste des doctorants) : raison et période communes, une demande par doctorant.
 * Tout ou rien : une ligne refusée et aucune inscription ne change.
 */
class BasculeDerogationsRequest extends FormRequest
{
    public const LIGNES_MAX = 100;

    /** @var Collection<int, Inscription>|null */
    private ?Collection $inscriptions = null;

    public function authorize(): bool
    {
        return $this->user()->estSuperAdmin()
            && $this->inscriptions()->every(fn (Inscription $inscription): bool => $this->user()->can('update', $inscription));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'motif' => ['required', 'string', 'max:2000'],
            'duree_mois' => ['required', 'integer', 'in:'.implode(',', BasculeDerogationRequest::DUREES)],
            'lignes' => ['required', 'array', 'min:1', 'max:'.self::LIGNES_MAX],
            'lignes.*.inscription' => ['required', 'integer', 'distinct', 'exists:inscriptions,id'],
            'lignes.*.demande' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.PieceJointe::TAILLE_MAX_KO],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $inscriptions = $this->inscriptions()->keyBy('id');

            foreach ((array) $this->input('lignes', []) as $index => $ligne) {
                $inscription = $inscriptions->get((int) ($ligne['inscription'] ?? 0));
                $refus = $inscription?->refusBasculeDerogation();

                if ($refus !== null) {
                    $validator->errors()->add("lignes.{$index}.inscription", $inscription->doctorant->nomComplet().' : '.$refus);
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motif.required' => 'Indiquez la raison de la dérogation.',
            'motif.max' => 'Raison trop longue (2 000 caractères au plus).',
            'duree_mois.required' => 'Choisissez la période.',
            'duree_mois.in' => 'Période : 3, 6, 9 ou 12 mois.',
            'lignes.required' => 'Choisissez au moins un doctorant.',
            'lignes.max' => 'Cent doctorants au plus à la fois.',
            'lignes.*.inscription.exists' => 'Inscription introuvable.',
            'lignes.*.inscription.distinct' => 'Ce doctorant est en double.',
            'lignes.*.demande.required' => 'Joignez la demande.',
            'lignes.*.demande.mimes' => 'PDF, JPG ou PNG seulement.',
            'lignes.*.demande.max' => 'Fichier trop lourd (10 Mo au plus).',
        ];
    }

    /**
     * Inscriptions visées, chargées une fois (avec l'année et le doctorant).
     *
     * @return Collection<int, Inscription>
     */
    public function inscriptions(): Collection
    {
        $ids = collect((array) $this->input('lignes', []))->pluck('inscription')->filter(fn (mixed $id): bool => is_numeric($id))->map(fn (mixed $id): int => (int) $id);

        return $this->inscriptions ??= Inscription::query()->with(['anneeUniversitaire', 'doctorant'])->whereKey($ids->all())->get();
    }
}
