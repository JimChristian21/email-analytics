<?php

namespace App\Http\Requests\Templates;

use App\Http\Requests\Concerns\SortsResults;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class EmailTemplateIndexRequest extends FormRequest
{
    use SortsResults;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            ...$this->sortRules(),
        ];
    }

    public function search(): ?string
    {
        $search = $this->validated('search');

        return is_string($search) ? $search : null;
    }

    protected function sortable(): array
    {
        return [
            'name' => 'name',
            'subject' => 'subject',
            'updated_at' => 'updated_at',
        ];
    }
}
