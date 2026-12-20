<?php

namespace App\Filament\App\Resources\Patients\Resources\PatientHistories\Pages\Concerns;

use App\Models\AwaitingPatientEntry;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;

/**
 * Waiting-list workflow for patient history pages:
 * - "Save & Add to Waiting" (assistant) saves the history and keeps the patient in today's queue.
 * - A plain Save / Create (main doctor) completes the visit and removes the patient from today's queue.
 */
trait ManagesWaitingList
{
    public bool $keepPatientInWaitingList = false;

    protected function completeWaitingVisit(): void
    {
        if ($this->keepPatientInWaitingList || ! $this->isPatientInTodaysWaitingList()) {
            return;
        }

        AwaitingPatientEntry::removeForClinicAndPatientOnDate(
            clinicId: $this->getWaitingListClinicId(),
            patientId: $this->getWaitingListPatientId(),
        );

        Notification::make()
            ->success()
            ->title('Visit completed - patient removed from today\'s waiting list')
            ->send();
    }

    protected function addPatientToTodaysWaitingList(): void
    {
        AwaitingPatientEntry::addForClinicAndPatient(
            clinicId: $this->getWaitingListClinicId(),
            patientId: $this->getWaitingListPatientId(),
        );

        Notification::make()
            ->success()
            ->title('Saved - patient is in today\'s waiting list')
            ->send();
    }

    protected function isPatientInTodaysWaitingList(): bool
    {
        $clinicId = $this->getWaitingListClinicId();
        $patientId = $this->getWaitingListPatientId();

        if (! $clinicId || ! $patientId) {
            return false;
        }

        return AwaitingPatientEntry::query()
            ->where('ClinicId', $clinicId)
            ->where('PatientId', $patientId)
            ->whereDate('QueueDate', now()->timezone(config('app.timezone'))->toDateString())
            ->exists();
    }

    protected function getWaitingListClinicId(): int|string|null
    {
        return Filament::getTenant()?->Id ?? $this->getRecord()?->patient?->ClinicId;
    }

    protected function getWaitingListPatientId(): int|string|null
    {
        return $this->getRecord()?->PatientId;
    }
}
