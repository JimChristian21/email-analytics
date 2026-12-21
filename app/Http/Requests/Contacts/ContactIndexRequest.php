<?php

namespace App\Http\Requests\Contacts;

use App\Enums\ContactStatus;
use App\Http\Requests\Concerns\SortsResults;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Filters shared by the contacts list and the CSV export.
 */
class ContactIndexRequest extends FormRequest
{
    use SortsResults;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(ContactStatus::class)],
            'group' => ['nullable', 'integer'],
            ...$this->sortRules(),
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

    protected function sortable(): array
    {
        return [
            // The list shows the name, or the address when there is none.
            'contact' => [DB::raw('COALESCE(first_name, last_name, email)'), 'last_name', 'email'],
            'company' => 'company',
            // Same precedence as Contact::status(): suppressed, unsubscribed, subscribed.
            'status' => DB::raw('CASE WHEN suppressed_at IS NOT NULL THEN 2 WHEN unsubscribed_at IS NOT NULL THEN 1 ELSE 0 END'),
            'created_at' => 'created_at',
        ];
    }
}
