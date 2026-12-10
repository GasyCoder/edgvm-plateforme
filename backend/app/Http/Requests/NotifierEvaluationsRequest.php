<?php

namespace App\Http\Requests;

use App\Models\ProcesVerbal;
use App\Support\DirecteurThese;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Envoi du résultat d'évaluations choisies : directeur de thèse en copie ou non, message facultatif,
 * e-mails des directeurs absents du répertoire. Une copie demandée sans e-mail est refusée : rien ne part.
 */
class NotifierEvaluationsRequest extends FormRequest
{
    /** @var Collection<int, ProcesVerbal>|null */
    private ?Collection $pvs = null;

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
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer', 'distinct', 'exists:proces_verbaux,id'],
            'directeur_en_copie' => ['boolean'],
            'message' => ['nullable', 'string', 'max:1000'],
            'emails_directeurs' => ['nullable', 'array'],
            'emails_directeurs.*' => ['nullable', 'email', 'max:190'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! $this->boolean('directeur_en_copie')) {
                return;
            }

            $manquants = $this->pvs()
                ->map(fn (ProcesVerbal $pv) => $pv->doctorant->directeur_these)
                ->filter(fn (?string $directeur) => filled($directeur) && $this->emailDirecteur($directeur) === null)
                ->unique()
                ->values();

            if ($manquants->isNotEmpty()) {
                $validator->errors()->add('emails_directeurs', 'E-mail du directeur à saisir : '.$manquants->implode(', ').'.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.required' => 'Choisissez au moins une évaluation.',
            'ids.*.exists' => 'Évaluation introuvable.',
            'message.max' => 'Message trop long (1 000 caractères au plus).',
            'emails_directeurs.*.email' => 'Adresse e-mail non valide.',
        ];
    }

    /**
     * E-mail du directeur : saisi dans le dialogue, sinon celui du répertoire des membres d'équipe.
     */
    public function emailDirecteur(string $directeur): ?string
    {
        $saisi = trim((string) ($this->input('emails_directeurs')[$directeur] ?? ''));

        return $saisi !== '' ? mb_strtolower($saisi) : DirecteurThese::trouver($directeur)?->email;
    }

    /**
     * @return Collection<int, ProcesVerbal>
     */
    public function pvs(): Collection
    {
        return $this->pvs ??= ProcesVerbal::query()
            ->with(['doctorant.user', 'doctorant.equipeAccueil', 'passage.seance'])
            ->whereKey((array) $this->input('ids', []))
            ->orderBy('id')
            ->get();
    }
}
