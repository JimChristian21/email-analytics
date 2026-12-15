<?php

namespace App\Http\Requests\Contacts;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ContactImportRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'group_id' => ['nullable', 'integer', 'exists:contact_groups,id', 'prohibits:new_group_name'],
            'new_group_name' => ['nullable', 'string', 'max:100', 'unique:contact_groups,name'],
            'update_existing' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_group_name.unique' => 'A group with this name already exists. Choose it from the list instead.',
            'group_id.prohibits' => 'Choose an existing group or create a new one, not both.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('new_group_name')) {
            $this->merge(['new_group_name' => trim($this->string('new_group_name')->toString())]);
        }
    }
}
