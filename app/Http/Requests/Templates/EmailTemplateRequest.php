<?php

namespace App\Http\Requests\Templates;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class EmailTemplateRequest extends FormRequest
{
    /**
     * A sender name without an address would never be used.
     */
    protected function prepareForValidation(): void
    {
        if (blank($this->input('from_email'))) {
            $this->merge(['from_email' => null, 'from_name' => null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'subject' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'from_name' => ['nullable', 'string', 'max:100', 'not_regex:/[\r\n]/'],
            'from_email' => ['nullable', 'email:rfc', 'max:255'],
            'html_body' => ['required', 'string', 'max:512000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subject.not_regex' => 'The subject may not contain line breaks.',
            'from_name.not_regex' => 'The sender name may not contain line breaks.',
        ];
    }
}
