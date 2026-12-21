<?php

namespace App\Http\Requests\Emails;

use App\Enums\EmailStatus;
use App\Http\Requests\Concerns\SortsResults;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmailIndexRequest extends FormRequest
{
    use SortsResults;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(EmailStatus::class)],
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

    protected function sortable(): array
    {
        return [...EmailPerformanceSorts::columns(), 'status' => 'status'];
    }
}
