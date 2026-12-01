<?php

namespace App\Http\Requests\Contacts;

use App\Enums\ContactBulkAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactBulkRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::enum(ContactBulkAction::class)],
            'ids' => ['required', 'array', 'min:1', 'max:1000'],
            'ids.*' => ['integer'],
            'group_id' => ['required_unless:action,delete', 'nullable', 'integer', 'exists:contact_groups,id'],
        ];
    }

    public function action(): ContactBulkAction
    {
        return ContactBulkAction::from($this->string('action')->toString());
    }

    /**
     * @return array<int, int>
     */
    public function ids(): array
    {
        return array_map(intval(...), (array) $this->validated('ids'));
    }
}
