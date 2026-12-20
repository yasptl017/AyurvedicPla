<?php

namespace App\Filament\App\Resources\Patients\Resources\PatientHistories\Pages;

use App\Filament\App\Resources\Patients\Resources\PatientHistories\PatientHistoryResource;
use App\Models\AwaitingPatientEntry;
use App\Models\Patient;
use App\Models\PatientHistory;
use App\Support\PatientHistoryVisibility;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditPatientHistory extends EditRecord
{
    protected static string $resource = PatientHistoryResource::class;

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()
            ->label('Save');
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getHeaderSaveAction(),
            $this->getAddToWaitingListAction(),
            $this->getPrintExaminationsAction('printExaminationsHeader'),
            $this->getPrintAction('printHeader'),
            $this->getPrintMedsAction('printMedsHeader'),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction(),
            $this->getPrintExaminationsAction('printExaminationsForm'),
            $this->getPrintAction('printForm'),
            $this->getPrintMedsAction('printMedsForm'),
            $this->getCancelFormAction(),
        ];
    }

    protected function getHeaderSaveAction(): Action
    {
        return Action::make('saveHeader')
            ->label('Save')
            ->color('primary')
            ->action('save');
    }

    protected function getAddToWaitingListAction(): Action
    {
        return Action::make('addToWaitingList')
            ->label(fn (): string => $this->isPatientInTodaysWaitingList() ? 'In Waiting' : 'Add to Waiting')
            ->icon(Heroicon::OutlinedClock)
            ->color('warning')
            ->disabled(fn (): bool => $this->isPatientInTodaysWaitingList())
            ->requiresConfirmation()
            ->modalHeading('Add patient to waiting list')
            ->modalDescription('This sends the patient back to today\'s waiting list.')
            ->action(function (PatientHistory $record): void {
                AwaitingPatientEntry::addForClinicAndPatient(
                    clinicId: $this->getWaitingListClinicId(),
                    patientId: $record->PatientId,
                );

                Notification::make()
                    ->success()
                    ->title('Patient added to today\'s waiting list')
                    ->send();
            });
    }

    protected function isPatientInTodaysWaitingList(): bool
    {
        $clinicId = $this->getWaitingListClinicId();

        if (! $clinicId) {
            return false;
        }

        return AwaitingPatientEntry::query()
            ->where('ClinicId', $clinicId)
            ->where('PatientId', $this->getRecord()->PatientId)
            ->whereDate('QueueDate', now()->timezone(config('app.timezone'))->toDateString())
            ->exists();
    }

    protected function getWaitingListClinicId(): int|string|null
    {
        return Filament::getTenant()?->Id ?? $this->getRecord()->patient?->ClinicId;
    }

    protected function getPrintAction(string $name): Action
    {
        return Action::make($name)
            ->label('Print')
            ->color('gray')
            ->icon(Heroicon::Printer)
            ->url(fn (PatientHistory $record): string => route('order.print', $record))
            ->openUrlInNewTab();
    }

    protected function getPrintMedsAction(string $name): Action
    {
        return Action::make($name)
            ->label('Print Meds')
            ->color('gray')
            ->icon(Heroicon::Printer)
            ->url(fn (PatientHistory $record): string => route('order.print-meds', $record))
            ->openUrlInNewTab();
    }

    protected function getPrintExaminationsAction(string $name): Action
    {
        return Action::make($name)
            ->label('PDF')
            ->color('gray')
            ->icon(Heroicon::DocumentText)
            ->url(fn (PatientHistory $record): string => route('order.print-examinations', $record))
            ->openUrlInNewTab();
    }

    public function getBreadcrumbs(): array
    {
        $breadcrumbs = parent::getBreadcrumbs();

        // Find and update the Patient edit page breadcrumb to use relation=0
        foreach ($breadcrumbs as $url => $label) {
            if (str_contains($url, 'relation=patientHistories')) {
                $newUrl = str_replace('relation=patientHistories', 'relation=0', $url);
                unset($breadcrumbs[$url]);
                $breadcrumbs[$newUrl] = $label;
                break;
            }
        }

        return $breadcrumbs;
    }

    protected function afterSave(): void
    {
        $this->syncPatientDetails();
        // Relationship-only edits (vitals, diseases, etc.) must also count as history activity.
        $this->getRecord()->touch();
    }

    protected function syncPatientDetails(): void
    {
        if (! PatientHistoryVisibility::isVisible('info')) {
            return;
        }

        $patientId = $this->getRecord()?->PatientId;

        if (! $patientId) {
            return;
        }

        $state = $this->form->getRawState();
        $complainOf = data_get($state, 'patient_complain_of');
        $updates = [
            'complain_of' => filled($complainOf) ? trim((string) $complainOf) : null,
        ];
        if (array_key_exists('patient_remark', $state)) {
            $updates['Remark'] = filled($state['patient_remark']) ? trim((string) $state['patient_remark']) : null;
        }

        Patient::query()
            ->where('Id', $patientId)
            ->update($updates);
    }
}
