<?php

namespace App\Http\Requests\Bff;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSystemSettingsRequest extends FormRequest
{
    /**
     * Authorize request validation; the super admin role guard is enforced by route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'max_lobby_devices' => ['required', 'integer', 'between:1,100'],
            'kiosk_idle_timeout_seconds' => ['required', 'integer', 'between:30,3600'],
            'pin_max_failed_attempts' => ['required', 'integer', 'between:1,20'],
            'pin_lockout_minutes' => ['required', 'integer', 'between:1,1440'],
        ];
    }
}
