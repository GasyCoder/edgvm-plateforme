<?php

namespace App\Http\Requests;

use App\Support\Sms;
use Illuminate\Foundation\Http\FormRequest;

/**
 * SMS automatiques choisis par l'École.
 */
class ReglagesSmsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->estSuperAdmin();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_map(fn (): array => ['sometimes', 'boolean'], Sms::AUTOMATIQUES);
    }
}
