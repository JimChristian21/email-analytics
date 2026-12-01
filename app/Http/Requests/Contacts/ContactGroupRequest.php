<?php

namespace App\Http\Requests\Contacts;

use App\Models\ContactGroup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContactGroupRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $group = $this->route('group');

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('contact_groups', 'name')->ignore($group instanceof ContactGroup ? $group->id : null),
            ],
            'description' => ['nullable', 'string', 'max:500'],
        ];
    }
}
