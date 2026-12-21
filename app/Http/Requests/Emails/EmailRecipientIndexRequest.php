<?php

namespace App\Http\Requests\Emails;

use App\Enums\RecipientStatus;
use App\Http\Requests\Concerns\SortsResults;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Filters and sorting of the recipients table on an email's page.
 */
class EmailRecipientIndexRequest extends FormRequest
{
    use SortsResults;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(RecipientStatus::class)],
            ...$this->sortRules(),
        ];
    }

    /**
     * @return array{search: string|null, status: string|null}
     */
    public function filters(): array
    {
        return [
            'search' => $this->validated('search'),
            'status' => $this->validated('status'),
        ];
    }

    /**
     * files_count is a withCount alias, so the query selects from a subquery.
     */
    protected function sortable(): array
    {
        return [
            'recipient' => 'email',
            'role' => 'role',
            'status' => 'status',
            'opens' => 'opens_count',
            'link_clicks' => DB::raw('clicks_count - files_count'),
            'files' => 'files_count',
            'sent' => 'sent_at',
        ];
    }
}
