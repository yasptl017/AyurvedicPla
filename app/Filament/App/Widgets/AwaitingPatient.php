<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\Patients\PatientResource;
use App\Models\AwaitingPatientEntry;
use App\Support\AwaitingPatientColors;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class AwaitingPatient extends TableWidget
{
    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->extraAttributes(fn (): array => AwaitingPatientColors::tableAttributes())
            ->query(fn (): Builder => AwaitingPatientEntry::query()
                ->where('ClinicId', Filament::getTenant()?->Id)
                ->whereDate('QueueDate', now()->timezone(config('app.timezone'))->toDateString())
                ->with([
                    'patient' => fn ($query) => AwaitingPatientColors::withHistoryActivity($query->getQuery()),
                ])
                ->latest('CreatedDate'))
            ->recordUrl(fn (AwaitingPatientEntry $record): string => PatientResource::getUrl('edit', ['record' => $record->PatientId]))
            ->columns([
                TextColumn::make('patient')
                    ->color('primary')
                    ->label('Name')
                    ->formatStateUsing(fn (AwaitingPatientEntry $record) => trim(implode(' ', array_filter([
                        $record->patient?->FirstName,
                        $record->patient?->MiddleName,
                        $record->patient?->LastName,
                    ]))))
                    ->description(fn (AwaitingPatientEntry $record) => $record->patient?->Email)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'patient',
                        fn (Builder $patientQuery) => $patientQuery->where(fn (Builder $nameQuery) => $nameQuery
                            ->where('FirstName', 'like', "%{$search}%")
                            ->orWhere('MiddleName', 'like', "%{$search}%")
                            ->orWhere('LastName', 'like', "%{$search}%")
                            ->orWhere('Email', 'like', "%{$search}%"))
                    ))
                    ->sortable('PatientId')
                    ->weight('bold'),

                TextColumn::make('CreatedDate')
                    ->label('Awaiting Since')
                    ->dateTime('d/m/Y h:i A', config('app.timezone'))
                    ->sortable(),

                TextColumn::make('patient.Gender')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Male' => 'info',
                        'Female' => 'danger',
                        default => 'gray',
                    })
                    ->description(fn (AwaitingPatientEntry $record) => $record->patient?->AgeGroup)
                    ->sortable(),

                TextColumn::make('patient.BirthDate')
                    ->label('Date of Birth')
                    ->date('d/m/Y')
                    ->description(fn (AwaitingPatientEntry $record) => "{$record->patient?->AgeYear}, {$record->patient?->AgeMonth}")
                    ->sortable(),

                TextColumn::make('patient.Weight')
                    ->numeric()
                    ->suffix(' kg')
                    ->sortable(),

                TextColumn::make('patient.MobileNo')
                    ->label('Contact')
                    ->icon('heroicon-m-phone')
                    ->copyable()
                    ->description(fn (AwaitingPatientEntry $record) => Str::limit($record->patient?->Address, 30))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas(
                        'patient',
                        fn (Builder $patientQuery) => $patientQuery->where(fn (Builder $contactQuery) => $contactQuery
                            ->where('MobileNo', 'like', "%{$search}%")
                            ->orWhere('Address', 'like', "%{$search}%"))
                    )),

            ])
            ->filters([
                //
            ])
            ->recordActions([
                Action::make('remove')
                    ->label('Remove')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->action(function (AwaitingPatientEntry $record): void {
                        $record->delete();

                        Notification::make()
                            ->success()
                            ->title('Patient removed from today\'s waiting list')
                            ->send();
                    }),
            ])
            ->recordClasses(fn (AwaitingPatientEntry $record) => AwaitingPatientColors::rowClass($record->patient))
            ->toolbarActions([
                BulkActionGroup::make([
                    //
                ]),
            ]);
    }
}
