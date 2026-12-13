<?php

namespace App\Filament\App\Widgets;

use App\Enums\PaymentMode;
use App\Models\Patient;
use App\Models\PatientHistory;
use App\Support\ExcelExport;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Pharmarcy extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => PatientHistory::query()
                ->whereHas('patient', fn ($query) => $query->where('ClinicId', Filament::getTenant()->Id))
                ->whereIn(DB::raw('(PatientId, CreatedDate)'), function ($query) {
                    $query->select('PatientId', DB::raw('MAX(CreatedDate)'))
                        ->from('patienthistories')
                        ->groupBy('PatientId');
                })
                ->latest('CreatedDate'))
            ->columns([
                TextColumn::make('patient')
                    ->label('Name')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'patient',
                        fn (Builder $patientQuery) => $patientQuery->where(fn (Builder $nameQuery) => $nameQuery
                            ->where('FirstName', 'like', "%{$search}%")
                            ->orWhere('MiddleName', 'like', "%{$search}%")
                            ->orWhere('LastName', 'like', "%{$search}%")
                            ->orWhere('MobileNo', 'like', "%{$search}%"))
                    ))
                    ->formatStateUsing(fn ($state): string => trim(implode(' ', array_filter([
                        $state->FirstName,
                        $state->MiddleName,
                        $state->LastName,
                    ]))))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy(
                        Patient::query()
                            ->select('FirstName')
                            ->whereColumn('patients.Id', 'patienthistories.PatientId')
                            ->limit(1),
                        $direction,
                    )),
                TextColumn::make('diseases.Name')
                    ->label('Clinical Details')
                    ->badge()
                    ->limitList(2)
                    ->separator(',')
                    ->description(fn (PatientHistory $record) => 'Symptoms: '.$record->symptoms->pluck('Name')->take(3)->implode(', '))
                    ->wrap(),
                // Stack 2: Prescriptions
                TextColumn::make('prescriptions_count')
                    ->counts('prescriptions')
                    ->label('Meds')
                    ->badge()
                    ->color('gray')
                    ->alignCenter(),
                // Stack 3: Financials (Consultation + Medicine Fees)
                TextColumn::make('ConsultationFee')
                    ->label('Fees')
                    ->numeric()
                    ->weight(FontWeight::Bold)
                    ->prefix('Consult: ')
                    ->suffix(fn (PatientHistory $record): string => $record->ConsultationFeePaymentMode ? ' ('.$record->ConsultationFeePaymentMode->getLabel().')' : '')
                    ->description(fn (PatientHistory $record) => 'Meds: '.number_format($record->MedicinesFee)
                        .($record->MedicinesFeePaymentMode ? ' ('.$record->MedicinesFeePaymentMode->getLabel().')' : ''))
                    ->sortable(),
                // Stack 4: Timeline (Created + Next Date)
                TextColumn::make('CreatedDate')
                    ->label('Timeline')
                    ->dateTime('d/m/Y h:i A', config('app.timezone'))
                    ->sortable()
                    ->description(fn (PatientHistory $record) => $record->NextAppointmentDate
                        ? 'Next: '.$record->NextAppointmentDate->timezone(config('app.timezone'))->format('d/m/Y')
                        : 'No follow-up'
                    ),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                Action::make('exportExcel')
                    ->label('Export to Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->action(fn (): StreamedResponse => $this->exportToExcel()),
            ])
            ->recordActions([
                Action::make('editFees')
                    ->label(fn (PatientHistory $record): string => $this->hasFees($record) ? 'Edit Fees' : 'Add Fees')
                    ->button()
                    ->color(fn (PatientHistory $record): string => $this->hasFees($record) ? 'warning' : 'success')
                    ->icon(fn (PatientHistory $record): string => $this->hasFees($record) ? 'heroicon-o-pencil-square' : 'heroicon-o-currency-rupee')
                    ->modalHeading(fn (PatientHistory $record): string => $this->hasFees($record) ? 'Edit Fees' : 'Add Fees')
                    ->modalWidth('md')
                    ->fillForm(fn (PatientHistory $record): array => [
                        'ConsultationFee' => (float) $record->ConsultationFee ?: null,
                        'ConsultationFeePaymentMode' => $record->ConsultationFeePaymentMode ?? PaymentMode::Cash,
                        'MedicinesFee' => (float) $record->MedicinesFee ?: null,
                        'MedicinesFeePaymentMode' => $record->MedicinesFeePaymentMode ?? PaymentMode::Cash,
                    ])
                    ->schema([
                        TextInput::make('ConsultationFee')
                            ->label('Consultation Fee')
                            ->numeric()
                            ->minValue(0),
                        ToggleButtons::make('ConsultationFeePaymentMode')
                            ->label('Consultation Fee Paid By')
                            ->options(PaymentMode::class)
                            ->inline()
                            ->required(),
                        TextInput::make('MedicinesFee')
                            ->label('Medicines Fee')
                            ->numeric()
                            ->minValue(0),
                        ToggleButtons::make('MedicinesFeePaymentMode')
                            ->label('Medicines Fee Paid By')
                            ->options(PaymentMode::class)
                            ->inline()
                            ->required(),
                    ])
                    ->action(function (PatientHistory $record, array $data): void {
                        $record->update([
                            'ConsultationFee' => (float) ($data['ConsultationFee'] ?? 0),
                            'ConsultationFeePaymentMode' => $data['ConsultationFeePaymentMode'] ?? null,
                            'MedicinesFee' => (float) ($data['MedicinesFee'] ?? 0),
                            'MedicinesFeePaymentMode' => $data['MedicinesFeePaymentMode'] ?? null,
                        ]);

                        Notification::make()
                            ->success()
                            ->title('Fees saved')
                            ->send();
                    }),
                Action::make('view')
                    ->button()
                    ->color('info')
                    ->icon('heroicon-o-eye')
                    ->modalHeading('Prescription Details')
                    ->modalContent(fn (PatientHistory $record): HtmlString => new HtmlString(
                        view('order.view-modal', [
                            'history' => $record,
                            'patient' => $record->patient,
                            'clinic' => $record->patient->clinic,
                        ])->render()
                    ))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->slideOver()
                    ->modalWidth('5xl'),
                Action::make('print')
                    ->button()
                    ->color('gray')
                    ->icon('heroicon-o-printer')
                    ->url(fn (PatientHistory $record): string => route('order.print', $record))
                    ->openUrlInNewTab(),
                Action::make('printMeds')
                    ->button()
                    ->label('Print Meds')
                    ->color('gray')
                    ->icon('heroicon-o-printer')
                    ->url(fn (PatientHistory $record): string => route('order.print-meds', $record))
                    ->openUrlInNewTab(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    //
                ]),
            ]);
    }

    protected function hasFees(PatientHistory $record): bool
    {
        return (float) $record->ConsultationFee > 0 || (float) $record->MedicinesFee > 0;
    }

    protected function exportToExcel(): StreamedResponse
    {
        $timezone = config('app.timezone');

        $rows = $this->getFilteredSortedTableQuery()
            ->with(['patient', 'diseases', 'symptoms', 'prescriptions.medicine'])
            ->get()
            ->map(fn (PatientHistory $record): array => [
                $record->CreatedDate?->timezone($timezone)->format('d/m/Y h:i A'),
                trim(implode(' ', array_filter([$record->patient?->FirstName, $record->patient?->MiddleName, $record->patient?->LastName]))),
                $record->patient?->MobileNo,
                $record->diseases->pluck('Name')->filter()->implode(', '),
                $record->symptoms->pluck('Name')->filter()->implode(', '),
                $record->prescriptions->map(fn ($prescription): ?string => $prescription->medicine?->Name)->filter()->implode(', '),
                $record->prescriptions->count(),
                (float) $record->ConsultationFee,
                $record->ConsultationFeePaymentMode?->getLabel(),
                (float) $record->MedicinesFee,
                $record->MedicinesFeePaymentMode?->getLabel(),
                (float) $record->ConsultationFee + (float) $record->MedicinesFee,
                $record->NextAppointmentDate?->timezone($timezone)->format('d/m/Y'),
            ]);

        return ExcelExport::download('pharmacy', [
            'Visit Date', 'Patient Name', 'Mobile No', 'Diseases', 'Symptoms', 'Medicines',
            'Medicines Count', 'Consultation Fee', 'Consultation Paid By', 'Medicines Fee', 'Medicines Paid By', 'Total', 'Next Appointment',
        ], $rows);
    }
}
