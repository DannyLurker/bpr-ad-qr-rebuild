<?php

namespace App\Http\Requests\Bff;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class KioskPinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('pin'))) {
            $this->merge(['pin' => trim($this->input('pin'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['pin' => ['required', 'string', 'regex:/\A\d{6}\z/']];
    }
}
