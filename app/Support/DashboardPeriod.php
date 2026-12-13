<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class DashboardPeriod
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
    ) {}

    /**
     * Build the period from the dashboard filters: the selected month (default: current),
     * optionally narrowed by a From / To date.
     *
     * @param  array{month?: ?string, startDate?: ?string, endDate?: ?string}|null  $filters
     */
    public static function fromFilters(?array $filters): self
    {
        $timezone = config('app.timezone');
        $month = filled($filters['month'] ?? null)
            ? CarbonImmutable::createFromFormat('!Y-m', $filters['month'], $timezone)
            : CarbonImmutable::now($timezone);

        $start = filled($filters['startDate'] ?? null)
            ? CarbonImmutable::parse($filters['startDate'], $timezone)->startOfDay()
            : $month->startOfMonth();

        $end = filled($filters['endDate'] ?? null)
            ? CarbonImmutable::parse($filters['endDate'], $timezone)->endOfDay()
            : $month->endOfMonth();

        if ($end->lessThan($start)) {
            [$start, $end] = [$end->startOfDay(), $start->endOfDay()];
        }

        return new self($start, $end);
    }

    /**
     * @return array<string, string>
     */
    public static function monthOptions(int $count = 24): array
    {
        $options = [];
        $month = CarbonImmutable::now(config('app.timezone'))->startOfMonth();

        for ($i = 0; $i < $count; $i++) {
            $options[$month->format('Y-m')] = $month->format('F Y');
            $month = $month->subMonth();
        }

        return $options;
    }

    public function label(): string
    {
        if ($this->start->isSameDay($this->start->startOfMonth()) && $this->end->isSameDay($this->start->endOfMonth())) {
            return $this->start->format('F Y');
        }

        return $this->start->format('d/m/Y').' - '.$this->end->format('d/m/Y');
    }

    public function apply(Builder $query, string $column = 'CreatedDate'): Builder
    {
        return $query->whereBetween($column, [
            $this->start->toDateTimeString(),
            $this->end->toDateTimeString(),
        ]);
    }
}
