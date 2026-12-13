<?php

namespace App\Filament\App\Widgets;

use App\Models\Patient;
use App\Models\PatientHistory;
use App\Support\DashboardPeriod;
use Filament\Facades\Filament;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class StatsOverview extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected function getStats(): array
    {
        $clinicId = Filament::getTenant()?->Id;
        $period = DashboardPeriod::fromFilters($this->pageFilters);
        $periodLabel = $period->label();

        $clinicHistories = fn (): Builder => PatientHistory::query()
            ->whereHas('patient', fn ($query) => $query->where('ClinicId', $clinicId));

        $todayPatientIds = $clinicHistories()
            ->whereDate('CreatedDate', now())
            ->pluck('PatientId')
            ->unique();

        $todayNewPatients = 0;
        $todayOldPatients = 0;

        foreach ($todayPatientIds as $patientId) {
            $isNew = PatientHistory::query()->where('PatientId', $patientId)->count() === 1;

            if ($isNew) {
                $todayNewPatients++;
            } else {
                $todayOldPatients++;
            }
        }

        $todayMedicinesFee = $clinicHistories()->whereDate('CreatedDate', now())->sum('MedicinesFee');
        $todayConsultationFee = $clinicHistories()->whereDate('CreatedDate', now())->sum('ConsultationFee');

        $periodPatients = $period->apply($clinicHistories())
            ->distinct('PatientId')
            ->count('PatientId');
        $periodMedicinesFee = $period->apply($clinicHistories())->sum('MedicinesFee');
        $periodConsultationFee = $period->apply($clinicHistories())->sum('ConsultationFee');

        $totalPatients = Patient::query()->where('ClinicId', $clinicId)->count();

        return [
            Stat::make('Today Patients', $todayPatientIds->count()),
            Stat::make('Today New Patients', $todayNewPatients),
            Stat::make('Today Old Patients', $todayOldPatients),
            Stat::make('Today Medicines Collection', $this->formatAmount($todayMedicinesFee)),
            Stat::make('Today Consultation Collection', $this->formatAmount($todayConsultationFee)),
            Stat::make('Patients', $periodPatients)->description($periodLabel),
            Stat::make('Medicines Collection', $this->formatAmount($periodMedicinesFee))->description($periodLabel),
            Stat::make('Consultation Collection', $this->formatAmount($periodConsultationFee))->description($periodLabel),
            Stat::make('Total Patients', $totalPatients),
        ];
    }

    protected function formatAmount(float|int|string|null $amount): string
    {
        return number_format(round((float) $amount));
    }
}
