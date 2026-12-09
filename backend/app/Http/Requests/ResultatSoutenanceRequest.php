<?php

namespace App\Http\Requests;

use App\Enums\MentionSoutenance;
use App\Models\Passage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Résultat d'une soutenance : mention décernée par le jury et observation. Sans mention, la soutenance reste « à venir ».
 */
class ResultatSoutenanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->passage()->seance);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'mention' => ['nullable', Rule::enum(MentionSoutenance::class)],
            'observation' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function passage(): Passage
    {
        return $this->route('passage')->loadMissing('seance');
    }
}
