<?php

namespace App\Http\Requests;

use App\Enums\StatutDoctorant;
use App\Models\Doctorant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Doctorants cochés à supprimer (administration seulement). Les candidats ont leur propre suppression.
 */
class SupprimerDoctorantsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Doctorant::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['string', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.*' => 'Choisissez de 1 à 100 doctorants.',
            'ids.*.*' => 'Doctorant inconnu.',
        ];
    }

    /**
     * @return Collection<int, Doctorant>
     */
    public function selection(): Collection
    {
        return Doctorant::query()->whereIn('uuid', $this->validated('ids'))->where('statut', '!=', StatutDoctorant::Candidat->value)
            ->orderBy('nom')->orderBy('prenoms')->get();
    }
}
