<?php

namespace App\Http\Requests;

use App\Models\Passage;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Scan ou photo du PV de soutenance signé par le jury.
 */
class PvSoutenanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('passage')->seance);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'fichier' => ['required', 'file', 'mimes:'.implode(',', Passage::PV_EXTENSIONS), 'max:'.Passage::PV_TAILLE_MAX_KO],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fichier.required' => 'Choisissez le scan du PV signé.',
            'fichier.mimes' => 'Formats acceptés : PDF, JPG, PNG.',
            'fichier.max' => 'Le fichier ne doit pas dépasser 10 Mo.',
            'fichier.uploaded' => "Le fichier n'a pas pu être envoyé (il dépasse peut-être 10 Mo).",
        ];
    }
}
