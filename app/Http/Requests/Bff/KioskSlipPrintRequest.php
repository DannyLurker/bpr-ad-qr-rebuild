<?php

namespace App\Http\Requests\Bff;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class KioskSlipPrintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['account_number', 'initiator_phone_number', 'source_of_funds', 'remarks'] as $field) {
            $value = $this->input($field);

            if (! is_string($value)) {
                continue;
            }

            $trimmed = trim($value);
            $this->merge([$field => $trimmed === '' ? null : $trimmed]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $minimumAmount = max(1, (int) config('bpr.kiosk.transaction_min_amount', 1));
        $amountRules = ['required', 'integer', 'min:'.$minimumAmount];
        $maximumAmount = config('bpr.kiosk.transaction_max_amount');

        if (is_int($maximumAmount) && $maximumAmount >= $minimumAmount) {
            $amountRules[] = 'max:'.$maximumAmount;
        }

        return [
            'idempotency_key' => ['required', 'uuid'],
            'preview_token' => ['required', 'string', 'max:2048'],
            'account_number' => ['nullable', 'string', 'max:50'],
            'amount' => $amountRules,
            'initiator_phone_number' => [
                'nullable',
                'string',
                'max:50',
                'regex:/\A(?:\+62|0)?[0-9]{8,15}\z/',
            ],
            'source_of_funds' => ['nullable', 'string', 'max:150'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ];
    }
}
