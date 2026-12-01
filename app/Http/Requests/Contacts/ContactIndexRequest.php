<?php

namespace App\Http\Requests\Contacts;

use App\Enums\ContactStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters shared by the contacts list and the CSV export.
 */
class ContactIndexRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(ContactStatus::class)],
            'group' => ['nullable', 'integer'],
        ];
    }

    /**
     * @return array{search: string|null, status: string|null, group: int|null}
     */
    public function filters(): array
    {
        return [
            'search' => $this->validated('search'),
            'status' => $this->validated('status'),
            'group' => $this->filled('group') ? (int) $this->validated('group') : null,
        ];
    }

    public function status(): ?ContactStatus
    {
        return ContactStatus::tryFrom((string) $this->validated('status'));
    }
}
