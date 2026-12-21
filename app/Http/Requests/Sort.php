<?php

namespace App\Http\Requests;

use App\Enums\SortDirection;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The column a list is sorted by, as chosen in a table header.
 * Without a choice the list keeps its own default order.
 */
final readonly class Sort
{
    /**
     * @param  list<string|Expression>  $columns  What the key sorts by, most significant first.
     */
    public function __construct(
        public ?string $key = null,
        public SortDirection $direction = SortDirection::Asc,
        public array $columns = [],
    ) {}

    /**
     * Orders the query by the chosen columns, then by key so pages stay
     * stable when values repeat; without a choice applies $default.
     *
     * @template TModel of Model
     * @template TQuery of Builder<TModel>|Relation<TModel, *, *>
     *
     * @param  TQuery  $query
     * @param  callable(TQuery): mixed  $default
     * @return TQuery
     */
    public function apply(Builder|Relation $query, callable $default): Builder|Relation
    {
        if ($this->key === null) {
            $default($query);

            return $query;
        }

        foreach ($this->columns as $column) {
            $query->orderBy($column, $this->direction->value);
        }

        $query->orderBy($query->getModel()->getQualifiedKeyName(), $this->direction->value);

        return $query;
    }

    /**
     * The choice as the page receives it, to show in the table header.
     *
     * @return array{sort: string|null, direction: string|null}
     */
    public function toArray(): array
    {
        return [
            'sort' => $this->key,
            'direction' => $this->key !== null ? $this->direction->value : null,
        ];
    }
}
