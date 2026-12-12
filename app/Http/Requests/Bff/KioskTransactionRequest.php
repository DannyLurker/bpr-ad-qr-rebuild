<?php

namespace App\Http\Requests\Bff;

use App\Enums\TransactionType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class KioskTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('transaction_type'))) {
            $this->merge(['transaction_type' => trim($this->input('transaction_type'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['transaction_type' => ['required', 'string', Rule::enum(TransactionType::class)]];
    }
}
