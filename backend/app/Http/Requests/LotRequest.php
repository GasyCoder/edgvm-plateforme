<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Lectures demandées ensemble (`u[]`) : des adresses de l'API de l'interface, jamais un autre site, un document ni un autre lot.
 */
class LotRequest extends FormRequest
{
    public const MAXIMUM = 12;

    /** Les droits sont vérifiés par la route de chaque adresse. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'u' => ['required', 'array', 'list', 'max:'.self::MAXIMUM],
            'u.*' => ['required', 'string', 'max:500', 'regex:#^/api/(?!lot(?:[/?]|$)|public/)[A-Za-z0-9_/-]+(?:\?[^\#\s]*)?$#D'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'u.required' => 'Aucune adresse demandée.',
            'u.max' => 'Trop d\'adresses demandées ensemble.',
            'u.*.regex' => 'Adresse refusée.',
        ];
    }

    /**
     * @return list<string>
     */
    public function adresses(): array
    {
        return array_values($this->validated('u'));
    }
}
