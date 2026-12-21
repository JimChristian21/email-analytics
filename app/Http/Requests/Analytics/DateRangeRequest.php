<?php

namespace App\Http\Requests\Analytics;

use App\Http\Requests\Concerns\SortsResults;
use App\Http\Requests\Emails\EmailPerformanceSorts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class DateRangeRequest extends FormRequest
{
    use SortsResults;

    public const int DEFAULT_DAYS = 30;

    public const int MAX_DAYS = 366;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            ...$this->sortRules(),
        ];
    }

    public function from(): CarbonImmutable
    {
        $from = $this->filled('from')
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->string('from')->toString())
            : null;

        $from = ($from ?: $this->to()->subDays(self::DEFAULT_DAYS - 1))->startOfDay();

        // Keep queries bounded.
        $earliest = $this->to()->subDays(self::MAX_DAYS - 1)->startOfDay();

        return $from->lessThan($earliest) ? $earliest : $from;
    }

    public function to(): CarbonImmutable
    {
        $to = $this->filled('to')
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->string('to')->toString())
            : null;

        return ($to ?: CarbonImmutable::now())->endOfDay();
    }

    /**
     * @return array{from: string, to: string}
     */
    public function range(): array
    {
        return ['from' => $this->from()->toDateString(), 'to' => $this->to()->toDateString()];
    }

    /**
     * Sorting of the email performance table on the analytics page.
     */
    protected function sortable(): array
    {
        return EmailPerformanceSorts::columns();
    }
}
