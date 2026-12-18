<?php

namespace App\Http\Requests\Bff;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListDiagnosticsRequest extends FormRequest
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
            'probe' => ['sometimes', 'string', Rule::in(['all', 'master', 'printer'])],
            'lobby_device_id' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'probe.in' => 'Jenis pemeriksaan tidak valid.',
            'lobby_device_id.integer' => 'ID perangkat kios harus berupa bilangan bulat.',
            'lobby_device_id.min' => 'ID perangkat kios harus lebih besar dari nol.',
        ];
    }
}
