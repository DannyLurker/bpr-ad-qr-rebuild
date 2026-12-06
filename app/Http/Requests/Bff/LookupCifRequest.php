<?php

namespace App\Http\Requests\Bff;

use App\Enums\MasterDataProjection;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LookupCifRequest extends FormRequest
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

        if (is_string($this->input('cif'))) {
            $merged['cif'] = trim($this->input('cif'));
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
            'cif' => ['required', 'string', 'min:1', 'max:32', 'regex:/\A[A-Za-z0-9.-]+\z/'],
            'projection' => ['nullable', 'string', Rule::enum(MasterDataProjection::class)],
        ];
    }
}
