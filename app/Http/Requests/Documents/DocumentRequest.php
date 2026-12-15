<?php

namespace App\Http\Requests\Documents;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DocumentRequest extends FormRequest
{
    /** Stays under the server's 30 MB request limit. */
    public const int MAX_FILE_KB = 25 * 1024;

    /**
     * Uploading requires a file; updating only renames.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'name' => ['required', 'string', 'max:150'],
            'file' => $creating
                ? ['required', 'file', 'max:'.self::MAX_FILE_KB, 'extensions:pdf', 'mimes:pdf']
                : ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.extensions' => 'Only PDF files can be uploaded.',
            'file.mimes' => 'Only PDF files can be uploaded.',
            'file.max' => 'The file may not be larger than 25 MB.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge(['name' => trim((string) $this->input('name'))]);
        }
    }
}
