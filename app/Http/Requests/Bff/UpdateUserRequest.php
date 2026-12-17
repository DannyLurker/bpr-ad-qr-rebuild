<?php

namespace App\Http\Requests\Bff;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $values = [];

        if (is_string($this->input('name'))) {
            $values['name'] = trim($this->input('name'));
        }

        if (is_string($this->input('email'))) {
            $values['email'] = Str::lower(trim($this->input('email')));
        }

        $this->merge($values);
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($this->route('user')),
            ],
            'is_active' => ['required', 'boolean'],
            'role' => ['missing'],
            'role_id' => ['missing'],
        ];
    }
}
