<?php

namespace App\Http\Requests\Bff;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class BulkQrPdfRequest extends FormRequest
{
    /**
     * Authorize request validation; the staff role guard is enforced by route middleware.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Trim string CIF items before validation while leaving other JSON types untouched.
     */
    protected function prepareForValidation(): void
    {
        $cifs = $this->input('cifs');

        if (! is_array($cifs)) {
            return;
        }

        $this->merge([
            'cifs' => array_map(
                static fn (mixed $cif): mixed => is_string($cif) ? trim($cif) : $cif,
                $cifs,
            ),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cifs' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'cifs.*' => ['string', 'regex:/^\d{6}$/', 'distinct'],
        ];
    }
}
