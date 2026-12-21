<?php

namespace App\Http\Requests\Concerns;

use App\Enums\SortDirection;
use App\Http\Requests\Sort;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Validation\Rule;

/**
 * Lets a list's form request accept ?sort=<key>&direction=asc|desc, limited
 * to the keys the list allows. Columns are never taken from the request.
 */
trait SortsResults
{
    /**
     * Allowed sort keys and what each one sorts by.
     *
     * @return array<string, string|Expression|list<string|Expression>>
     */
    abstract protected function sortable(): array;

    /**
     * @return array<string, array<mixed>>
     */
    protected function sortRules(): array
    {
        return [
            'sort' => ['nullable', 'string', Rule::in(array_keys($this->sortable()))],
            'direction' => ['nullable', Rule::enum(SortDirection::class)],
        ];
    }

    public function sort(): Sort
    {
        $key = $this->validated('sort');

        if (! is_string($key)) {
            return new Sort;
        }

        $columns = $this->sortable()[$key];

        return new Sort(
            $key,
            SortDirection::tryFrom((string) $this->validated('direction')) ?? SortDirection::Asc,
            is_array($columns) ? $columns : [$columns],
        );
    }
}
