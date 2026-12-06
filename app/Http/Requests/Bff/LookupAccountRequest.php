<?php

namespace App\Http\Requests\Bff;

use App\Enums\MasterDataProjection;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LookupAccountRequest extends FormRequest
{
    /**
     * Authorize request validation; role and projection ceilings are enforced in MasterDataLookupService.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Trim string inputs before validation.
     */
    protected function prepareForValidation(): void
    {
        $merged = [];

        if (is_string($this->input('account_number'))) {
            $merged['account_number'] = trim($this->input('account_number'));
        }

        if (is_string($this->input('projection'))) {
            $trimmedProjection = trim($this->input('projection'));
            $merged['projection'] = $trimmedProjection === '' ? null : $trimmedProjection;
        }

        if ($merged !== []) {
            $this->merge($merged);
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
            'account_number' => ['required', 'string', 'min:4', 'max:32', 'regex:/\A[A-Za-z0-9.-]+\z/'],
            'projection' => ['nullable', 'string', Rule::enum(MasterDataProjection::class)],
        ];
    }
}
