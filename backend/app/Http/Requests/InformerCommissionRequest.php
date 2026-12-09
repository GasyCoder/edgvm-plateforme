<?php

namespace App\Http\Requests;

use App\Models\Doctorant;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Transmission du livre à la commission de lecture : message facultatif de la scolarité (date de la commission,
 * consignes) ; par défaut, seuls les membres pas encore informés reçoivent l'e-mail.
 */
class InformerCommissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->doctorant());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'message' => ['nullable', 'string', 'max:1000'],
            'tous' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['message.max' => 'Message trop long (1000 caractères au plus).'];
    }

    public function doctorant(): Doctorant
    {
        return $this->route('doctorant');
    }
}
