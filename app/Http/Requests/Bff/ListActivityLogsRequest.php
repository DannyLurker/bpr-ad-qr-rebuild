<?php

namespace App\Http\Requests\Bff;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class ListActivityLogsRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    private const ACTION_GROUPS = [
        'auth',
        'kiosk',
        'master_data',
        'qr_token',
        'settings',
        'lobby_device',
        'user',
        'customer_pin',
        'log_viewer',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $values = [];

        if (is_string($this->input('cif'))) {
            $values['cif'] = trim($this->input('cif'));
        }

        if (is_string($this->input('lobby_device_email'))) {
            $values['lobby_device_email'] = Str::lower(trim($this->input('lobby_device_email')));
        }

        if (is_string($this->input('ip_address'))) {
            $values['ip_address'] = trim($this->input('ip_address'));
        }

        if (is_string($this->input('action_group'))) {
            $values['action_group'] = trim($this->input('action_group'));
        }

        if (is_string($this->input('sort'))) {
            $values['sort'] = trim($this->input('sort'));
        }

        $this->merge($values);
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'until' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'actor' => [
                'sometimes',
                'nullable',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $valid = $value === 'system'
                        || (is_int($value) && $value >= 1)
                        || (is_string($value) && ctype_digit($value) && (int) $value >= 1);

                    if (! $valid) {
                        $fail('Aktor tidak valid.');
                    }
                },
            ],
            'action_group' => ['sometimes', 'nullable', 'string', Rule::in(self::ACTION_GROUPS)],
            'cif' => ['sometimes', 'nullable', 'string', 'max:64'],
            'lobby_device_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'lobby_device_email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'ip_address' => ['sometimes', 'nullable', 'string', 'ip'],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in(['asc', 'desc'])],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $from = $this->input('from');
            $until = $this->input('until');

            if (is_string($from) && is_string($until) && $from > $until) {
                $validator->errors()->add('from', 'Tanggal mulai tidak boleh setelah tanggal akhir.');
            }
        });
    }
}
