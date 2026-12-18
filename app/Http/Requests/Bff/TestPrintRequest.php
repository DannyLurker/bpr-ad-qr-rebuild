<?php

namespace App\Http\Requests\Bff;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class TestPrintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'lobby_device_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lobby_device_id.required' => 'Perangkat kios wajib dipilih.',
            'lobby_device_id.integer' => 'ID perangkat kios harus berupa bilangan bulat.',
            'lobby_device_id.min' => 'ID perangkat kios harus lebih besar dari nol.',
        ];
    }
}
