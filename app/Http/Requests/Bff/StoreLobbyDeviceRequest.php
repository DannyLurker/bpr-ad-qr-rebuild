<?php

namespace App\Http\Requests\Bff;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreLobbyDeviceRequest extends FormRequest
{
    /**
     * Authorize request validation; the super admin role guard is enforced by route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Trim and normalize string inputs before validation while leaving the password untouched.
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('device_code'))) {
            $merge['device_code'] = Str::upper(trim($this->input('device_code')));
        }

        if (is_string($this->input('device_name'))) {
            $merge['device_name'] = trim($this->input('device_name'));
        }

        if (is_string($this->input('location'))) {
            $merge['location'] = trim($this->input('location'));
        }

        if (is_string($this->input('printer_ip'))) {
            $printerIp = trim($this->input('printer_ip'));
            $merge['printer_ip'] = $printerIp === '' ? null : $printerIp;
        }

        if (is_string($this->input('email'))) {
            $merge['email'] = Str::lower(trim($this->input('email')));
        }

        if ($merge !== []) {
            $this->merge($merge);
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
            'device_code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('lobby_devices', 'device_code'),
            ],
            'device_name' => ['required', 'string', 'max:150'],
            'location' => ['nullable', 'string', 'max:150'],
            'printer_ip' => ['nullable', 'string', 'ip'],
            'is_active' => ['sometimes', 'boolean'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'password' => ['required', 'string', Password::defaults()],
        ];
    }
}
