<?php

namespace App\Filament\App\Resources\Patients\Tables;

use App\Models\AwaitingPatientEntry;
use App\Models\Disease;
use App\Models\Patient;
use App\Models\PatientHistory;
use App\Support\AwaitingPatientColors;
use App\Support\ExcelExport;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->extraAttributes(fn (): array => AwaitingPatientColors::tableAttributes())
            ->columns([
                // 1. STACKED: Full Name with Email below it
                TextColumn::make('FirstName')
                    ->label('Name')
                    ->formatStateUsing(fn ($record) => trim(implode(' ', array_filter([
                        $record->FirstName,
                        $record->MiddleName,
                        $record->LastName,
                    ]))))
                    ->description(fn ($record) => $record->Email) // Stacks Email here
                    ->searchable(['FirstName', 'LastName', 'MiddleName', 'Email'])
                    ->sortable('FirstName')
                    ->weight('bold'),

                TextColumn::make('latest_patient_history_id')
                    ->label('Medicine')
                    ->formatStateUsing(fn (?string $state) => $state ? 'View' : '-')
                    ->color(fn (?string $state) => $state ? 'primary' : null)
                    ->icon(fn (?string $state) => $state ? 'heroicon-o-eye' : null)
                    ->action(
                        Action::make('viewMedicine')
                            ->visible(fn ($record) => (bool) $record->latest_patient_history_id)
                            ->modalHeading('Prescription Details')
                            ->modalContent(function ($record): HtmlString {
                                $history = PatientHistory::query()->find($record->latest_patient_history_id);

                                return new HtmlString(
                                    view('order.view-modal', [
                                        'history' => $history,
                                        'patient' => $record,
                                        'clinic' => $record->clinic,
                                    ])->render()
                                );
                            })
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Close')
                            ->slideOver()
                            ->modalWidth('5xl')
                    ),

                TextColumn::make('latest_diagnosis')
                    ->label('Diagnosis')
                    ->wrap()
                    ->sortable(),

                // 4. STACKED: Phone with Address below
                TextColumn::make('MobileNo')
                    ->label('Contact')
                    ->icon('heroicon-m-phone')
                    ->formatStateUsing(fn (?string $state) => $state ?: '—')
                    ->copyable(fn ($record) => filled($record->MobileNo)) // Nice UX feature to copy number
                    ->description(fn ($record) => $record->Address ? Str::limit($record->Address, 30) : null)
                    ->searchable(['MobileNo', 'Address']),

                TextColumn::make('first_visit_date')
                    ->label('First Visit')
                    ->dateTime('d/m/Y h:i A', config('app.timezone'))
                    ->sortable(),

                TextColumn::make('last_visit_date')
                    ->label('Last Visit')
                    ->dateTime('d/m/Y h:i A', config('app.timezone'))
                    ->sortable(),

                TextColumn::make('next_appointment_date')
                    ->label('Next Appointment')
                    ->dateTime('d/m/Y h:i A', config('app.timezone'))
                    ->sortable(),
            ])
            ->headerActions([
                Action::make('exportExcel')
                    ->label('Export to Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->action(fn (HasTable $livewire) => static::exportToExcel($livewire)),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw('CASE WHEN active_awaiting_count > 0 THEN 0 ELSE 1 END')
                ->orderByRaw('CASE
                    WHEN active_awaiting_count > 0 THEN COALESCE(awaiting_created_date, patients.CreatedDate)
                    WHEN last_visit_date IS NULL THEN COALESCE(awaiting_created_date, patients.CreatedDate)
                    WHEN awaiting_created_date > last_visit_date THEN awaiting_created_date
                    ELSE last_visit_date
                END DESC')
                ->orderByDesc('patients.CreatedDate'))
            ->filters([
                Filter::make('visit_date_range')
                    ->label('Visit Dates')
                    ->form([
                        Select::make('date_field')
                            ->label('Date Type')
                            ->options([
                                'first_visit_date' => 'First Visit',
                                'last_visit_date' => 'Last Visit',
                                'next_appointment_date' => 'Next Appointment',
                            ]),
                        DatePicker::make('from')->label('From')->displayFormat('d/m/Y')->native(false),
                        DatePicker::make('until')->label('To')->displayFormat('d/m/Y')->native(false),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => static::applyVisitDateRangeFilter($query, $data))
                    ->indicateUsing(function (array $data): array {
                        $labels = [
                            'first_visit_date' => 'First Visit',
                            'last_visit_date' => 'Last Visit',
                            'next_appointment_date' => 'Next Appointment',
                        ];

                        $indicators = [];

                        if ($data['date_field'] ?? null) {
                            $indicators[] = 'Date Type: '.$labels[$data['date_field']];
                        }

                        if ($data['from'] ?? null) {
                            $indicators[] = 'From: '.\Carbon\Carbon::parse($data['from'])->format('d/m/Y');
                        }

                        if ($data['until'] ?? null) {
                            $indicators[] = 'To: '.\Carbon\Carbon::parse($data['until'])->format('d/m/Y');
                        }

                        return $indicators;
                    }),

                SelectFilter::make('disease')
                    ->label('Disease')
                    ->options(fn (): array => Disease::query()->orderBy('Name')->pluck('Name', 'Id')->filter()->all())
                    ->searchable()
                    ->multiple()
                    ->query(function (Builder $query, array $data): Builder {
                        if (empty($data['values'])) {
                            return $query;
                        }

                        return $query->whereHas(
                            'patientHistories',
                            fn (Builder $historyQuery) => $historyQuery->whereHas(
                                'diseases',
                                fn (Builder $diseaseQuery) => $diseaseQuery->whereIn('diseases.Id', $data['values'])
                            )
                        );
                    }),
            ])
            ->recordActions([
                Action::make('addToWaitingList')
                    ->label(fn ($record) => ($record->active_awaiting_count ?? 0) > 0 ? 'In Waiting' : 'Add to Waiting')
                    ->icon('heroicon-o-clock')
                    ->color('warning')
                    ->disabled(fn ($record) => ($record->active_awaiting_count ?? 0) > 0)
                    ->action(function ($record): void {
                        AwaitingPatientEntry::addForClinicAndPatient(
                            clinicId: Filament::getTenant()?->Id ?? $record->ClinicId,
                            patientId: $record->Id,
                        );

                        Notification::make()
                            ->success()
                            ->title('Patient added to today\'s waiting list')
                            ->send();
                    }),
                EditAction::make(),
                DeleteAction::make()
                    ->label('Remove')
                    ->modalHeading('Remove patient')
                    ->modalDescription('This removes the patient from the patient list and from today\'s waiting list.')
                    ->successNotificationTitle('Patient removed'),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->addSelect([
                    'first_visit_date' => PatientHistory::query()
                        ->selectRaw('MIN(CreatedDate)')
                        ->whereColumn('PatientId', 'patients.Id'),
                    'last_visit_date' => PatientHistory::query()
                        ->selectRaw('MAX(CreatedDate)')
                        ->whereColumn('PatientId', 'patients.Id'),
                    'next_appointment_date' => PatientHistory::query()
                        ->select('NextAppointmentDate')
                        ->whereColumn('PatientId', 'patients.Id')
                        ->orderByDesc('CreatedDate')
                        ->limit(1),
                    'latest_diagnosis' => DB::table('patienthistories as ph')
                        ->selectRaw("GROUP_CONCAT(DISTINCT d.Name ORDER BY d.Name SEPARATOR ', ')")
                        ->join('patienthistorydiseases as phd', 'phd.PatientHistoryId', '=', 'ph.Id')
                        ->join('diseases as d', 'd.Id', '=', 'phd.DiseaseId')
                        ->whereNull('ph.DeletedDate')
                        ->whereRaw(
                            'ph.Id = (
                                select ph2.Id
                                from patienthistories as ph2
                                where ph2.PatientId = patients.Id
                                  and ph2.DeletedDate is null
                                order by ph2.CreatedDate desc
                                limit 1
                            )'
                        ),
                    'latest_patient_history_id' => PatientHistory::query()
                        ->select('Id')
                        ->whereColumn('PatientId', 'patients.Id')
                        ->whereNull('DeletedDate')
                        ->orderByDesc('CreatedDate')
                        ->limit(1),
                    'awaiting_created_date' => AwaitingPatientEntry::query()
                        ->select('CreatedDate')
                        ->whereColumn('PatientId', 'patients.Id')
                        ->where('ClinicId', Filament::getTenant()?->Id)
                        ->orderByDesc('CreatedDate')
                        ->limit(1),
                ])
                ->tap(fn (Builder $query) => AwaitingPatientColors::withHistoryActivity($query))
                ->withCount([
                    'awaitingEntries as active_awaiting_count' => fn (Builder $awaitingQuery) => $awaitingQuery
                        ->where('ClinicId', Filament::getTenant()?->Id)
                        ->whereDate('QueueDate', now()->timezone(config('app.timezone'))->toDateString()),
                ]))
            ->recordClasses(fn ($record) => (int) ($record->active_awaiting_count ?? 0) > 0
                ? AwaitingPatientColors::rowClass($record)
                : null)
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }

    protected static function exportToExcel(HasTable $livewire): StreamedResponse
    {
        $formatDate = fn (mixed $date): ?string => filled($date) ? Carbon::parse($date)->format('d/m/Y') : null;

        $rows = $livewire->getFilteredSortedTableQuery()->get()->map(fn (Patient $patient): array => [
            trim(implode(' ', array_filter([$patient->FirstName, $patient->MiddleName, $patient->LastName]))),
            $patient->MobileNo,
            $patient->Email,
            $patient->Address,
            $patient->Gender ? Str::ucfirst($patient->Gender) : null,
            $formatDate($patient->BirthDate),
            $patient->Weight !== null ? (float) $patient->Weight : null,
            $patient->latest_diagnosis,
            $patient->consultation_fees_type,
            $patient->consultation_fees_amount !== null ? (float) $patient->consultation_fees_amount : null,
            (int) $patient->patient_histories_count,
            $formatDate($patient->first_visit_date),
            $formatDate($patient->last_visit_date),
            $formatDate($patient->next_appointment_date),
        ]);

        return ExcelExport::download('patients', [
            'Name', 'Mobile No', 'Email', 'Address', 'Gender', 'Birth Date', 'Weight',
            'Diagnosis', 'Consultation Fees', 'Consultation Fees Amount', 'Total Visits',
            'First Visit', 'Last Visit', 'Next Appointment',
        ], $rows);
    }

    protected static function applyVisitDateRangeFilter(Builder $query, array $data): Builder
    {
        $expression = static::getVisitDateExpression($data['date_field'] ?? null);

        if (! $expression) {
            return $query;
        }

        return $query
            ->when(
                $data['from'] ?? null,
                fn (Builder $builder, $date) => $builder->whereRaw("({$expression}) >= ?", [$date])
            )
            ->when(
                $data['until'] ?? null,
                fn (Builder $builder, $date) => $builder->whereRaw("({$expression}) <= ?", [$date])
            );
    }

    protected static function getVisitDateExpression(?string $field): ?string
    {
        return match ($field) {
            'first_visit_date' => 'select date(min(`CreatedDate`)) from `patienthistories` where `patienthistories`.`PatientId` = `patients`.`Id` and `patienthistories`.`DeletedDate` is null',
            'last_visit_date' => 'select date(max(`CreatedDate`)) from `patienthistories` where `patienthistories`.`PatientId` = `patients`.`Id` and `patienthistories`.`DeletedDate` is null',
            'next_appointment_date' => 'select date(`NextAppointmentDate`) from `patienthistories` where `patienthistories`.`PatientId` = `patients`.`Id` and `patienthistories`.`DeletedDate` is null order by `CreatedDate` desc limit 1',
            default => null,
        };
    }
}
