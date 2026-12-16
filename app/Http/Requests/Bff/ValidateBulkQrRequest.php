<?php

namespace App\Http\Requests\Bff;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ValidateBulkQrRequest extends FormRequest
{
    public ?string $fileContent = null;

    /**
     * Authorize request validation; the staff role guard is enforced by route middleware.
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
            'file' => ['required', 'file', 'extensions:txt', 'max:5120'],
        ];
    }

    /**
     * Get the custom validation error messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Berkas daftar CIF wajib dipilih.',
            'file.extensions' => 'Berkas harus berformat .txt.',
            'file.max' => 'Ukuran berkas maksimal 5 MB.',
        ];
    }

    /**
     * Add explicit content checks after the base file rules pass.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $file = $this->file('file');

            if (! $file instanceof UploadedFile) {
                return;
            }

            if ($validator->errors()->has('file')) {
                return;
            }

            $content = $this->uploadedFileContent($file);

            if ($content === '' || $file->getSize() === 0) {
                $validator->errors()->add('file', 'Berkas tidak berisi data CIF.');

                return;
            }

            if (str_contains($content, "\0") || ! mb_check_encoding($content, 'UTF-8')) {
                $validator->errors()->add('file', 'Berkas harus berupa teks UTF-8 yang valid.');
            }

            if (! $validator->errors()->has('file')) {
                $this->fileContent = $content;
            }
        });
    }

    private function uploadedFileContent(UploadedFile $file): string
    {
        $path = $file->getRealPath();

        if ($path === false) {
            return '';
        }

        $content = file_get_contents($path);

        return $content === false ? '' : $content;
    }
}
