<?php

namespace App\Filament\App\Widgets;

use App\Enums\PaymentMode;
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

        $todayPayments = $this->paymentModeTotals($clinicHistories()->whereDate('CreatedDate', now()));
        $periodPayments = $this->paymentModeTotals($period->apply($clinicHistories()));

        $totalPatients = Patient::query()->where('ClinicId', $clinicId)->count();

        return [
            Stat::make('Today Patients', $todayPatientIds->count()),
            Stat::make('Today New Patients', $todayNewPatients),
            Stat::make('Today Old Patients', $todayOldPatients),
            Stat::make('Today Medicines Collection', $this->formatAmount($todayMedicinesFee)),
            Stat::make('Today Consultation Collection', $this->formatAmount($todayConsultationFee)),
            Stat::make('Today Cash', $this->formatAmount($todayPayments['cash']))
                ->description($this->unmarkedDescription($todayPayments['unmarked'], 'Today'))
                ->color('success'),
            Stat::make('Today Online', $this->formatAmount($todayPayments['online']))
                ->description('Today')
                ->color('info'),
            Stat::make('Patients', $periodPatients)->description($periodLabel),
            Stat::make('Medicines Collection', $this->formatAmount($periodMedicinesFee))->description($periodLabel),
            Stat::make('Consultation Collection', $this->formatAmount($periodConsultationFee))->description($periodLabel),
            Stat::make('Cash Collection', $this->formatAmount($periodPayments['cash']))
                ->description($this->unmarkedDescription($periodPayments['unmarked'], $periodLabel))
                ->color('success'),
            Stat::make('Online Collection', $this->formatAmount($periodPayments['online']))
                ->description($periodLabel)
                ->color('info'),
            Stat::make('Total Patients', $totalPatients),
        ];
    }

    /**
     * Sum consultation and medicines fees by how each fee was paid, in a single query.
     *
     * @return array{cash: float, online: float, unmarked: float}
     */
    protected function paymentModeTotals(Builder $query): array
    {
        $cash = PaymentMode::Cash->value;
        $online = PaymentMode::Online->value;

        $totals = $query
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN ConsultationFeePaymentMode = ? THEN ConsultationFee ELSE 0 END), 0)'
                .' + COALESCE(SUM(CASE WHEN MedicinesFeePaymentMode = ? THEN MedicinesFee ELSE 0 END), 0) as cash_total',
                [$cash, $cash],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN ConsultationFeePaymentMode = ? THEN ConsultationFee ELSE 0 END), 0)'
                .' + COALESCE(SUM(CASE WHEN MedicinesFeePaymentMode = ? THEN MedicinesFee ELSE 0 END), 0) as online_total',
                [$online, $online],
            )
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN ConsultationFeePaymentMode IS NULL THEN ConsultationFee ELSE 0 END), 0)'
                .' + COALESCE(SUM(CASE WHEN MedicinesFeePaymentMode IS NULL THEN MedicinesFee ELSE 0 END), 0) as unmarked_total',
            )
            ->toBase()
            ->first();

        return [
            'cash' => (float) ($totals->cash_total ?? 0),
            'online' => (float) ($totals->online_total ?? 0),
            'unmarked' => (float) ($totals->unmarked_total ?? 0),
        ];
    }

    protected function unmarkedDescription(float $unmarkedAmount, string $label): string
    {
        if ($unmarkedAmount <= 0) {
            return $label;
        }

        return $label.' · '.$this->formatAmount($unmarkedAmount).' not marked cash/online';
    }

    protected function formatAmount(float|int|string|null $amount): string
    {
        return number_format(round((float) $amount));
    }
}
