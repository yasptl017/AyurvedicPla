<?php

namespace App\Filament\App\Widgets;

use App\Models\PatientHistory;
use App\Support\DashboardPeriod;
use Filament\Facades\Filament;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class MonthlyPatientsChart extends ChartWidget
{
    use InteractsWithPageFilters;

    protected int|string|array $columnSpan = 'full';

    public function getHeading(): string
    {
        return 'Patients - '.DashboardPeriod::fromFilters($this->pageFilters)->label();
    }

    protected function getData(): array
    {
        $clinicId = Filament::getTenant()?->Id;
        $period = DashboardPeriod::fromFilters($this->pageFilters);
        $timezone = config('app.timezone');

        $patientsPerDay = $period->apply(PatientHistory::query()
            ->whereHas('patient', fn ($query) => $query->where('ClinicId', $clinicId)))
            ->get(['PatientId', 'CreatedDate'])
            ->groupBy(fn (PatientHistory $history): string => $history->CreatedDate->timezone($timezone)->toDateString())
            ->map(fn ($histories): int => $histories->pluck('PatientId')->unique()->count());

        $labels = [];
        $data = [];

        for ($day = $period->start; $day->lessThanOrEqualTo($period->end); $day = $day->addDay()) {
            $labels[] = $day->format('d/m');
            $data[] = $patientsPerDay->get($day->toDateString(), 0);
        }

        return [
            'datasets' => [
                [
                    'label' => 'Patients',
                    'data' => $data,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
