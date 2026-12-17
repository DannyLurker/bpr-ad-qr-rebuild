<?php

namespace App\Http\Requests\Bff;

use App\Enums\RoleCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IndexUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('search'))) {
            $this->merge(['search' => trim($this->input('search'))]);
        }

        if (is_string($this->input('is_active'))) {
            $normalized = strtolower(trim($this->input('is_active')));

            if ($normalized === 'true' || $normalized === 'false') {
                $this->merge(['is_active' => $normalized === 'true']);
            }
        }
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'search' => ['sometimes', 'string', 'max:255'],
            'role' => ['sometimes', 'string', Rule::in(array_column(RoleCode::cases(), 'value'))],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
