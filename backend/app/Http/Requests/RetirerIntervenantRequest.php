<?php

namespace App\Http\Requests;

/**
 * Retire un modérateur (ou un membre du jury) de plusieurs passages de la séance où il intervient.
 */
class RetirerIntervenantRequest extends RemplacerIntervenantRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_diff_key(parent::rules(), ['membre' => true]);
    }
}
