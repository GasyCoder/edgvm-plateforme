<?php

namespace App\Http\Requests;

use App\Models\Seance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Passages à placer à une autre heure (`avant` : le passage dont ils prennent la place, sinon la fin) ou dans une autre séance.
 */
class DeplacerPassagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('seance')) && $this->user()->can('update', $this->destination());
    }

    /** Séance d'arrivée : celle de départ si aucune autre n'est choisie. */
    public function destination(): Seance
    {
        return ($this->filled('seance') ? Seance::query()->find($this->integer('seance')) : null) ?? $this->route('seance');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'passages' => ['required', 'array', 'min:1', 'max:200'],
            'passages.*' => ['integer', 'distinct', Rule::exists('passages', 'id')->where('seance_id', $this->route('seance')->id)],
            'seance' => ['nullable', 'integer', Rule::exists('seances', 'id')],
            'avant' => ['nullable', 'integer', Rule::notIn((array) $this->input('passages')), Rule::exists('passages', 'id')->where('seance_id', $this->destination()->id)],
            'moderateurs' => ['nullable', Rule::in(['creneau', 'passage'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'passages.required' => 'Choisissez au moins un passage.',
            'passages.*.exists' => 'Un des passages choisis n\'est plus dans cette séance : rechargez la page.',
            'seance.exists' => 'Cette séance n\'existe plus.',
            'avant.not_in' => 'Choisissez une autre place que la sienne.',
            'avant.exists' => 'Cette place n\'existe plus : rechargez la page.',
            'moderateurs.in' => 'Dites si les modérateurs restent à leur heure ou suivent leur doctorant.',
        ];
    }
}
