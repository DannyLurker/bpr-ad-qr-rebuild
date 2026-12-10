<?php

namespace App\Http\Requests\Bff;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreQrTokenRequest extends FormRequest
{
    /**
     * Authorize request validation; the staff role guard is enforced by route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Trim string inputs before validation while leaving other JSON types untouched.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('cif'))) {
            $this->merge(['cif' => trim($this->input('cif'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cif' => ['required', 'string', 'regex:/^\d{1,32}$/'],
        ];
    }
}
