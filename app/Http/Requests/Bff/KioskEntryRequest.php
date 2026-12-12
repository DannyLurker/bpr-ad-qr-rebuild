<?php

namespace App\Http\Requests\Bff;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class KioskEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $entryType = $this->input('entry_type');

        if (is_string($entryType)) {
            $this->merge(['entry_type' => trim($entryType)]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'entry_type' => ['required', 'string', Rule::in(['qr', 'account_number'])],
            'value' => ['required', 'string', 'max:512'],
        ];
    }
}
