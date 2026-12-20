<?php

use App\Filament\App\Resources\Patients\Resources\PatientHistories\Pages\CreatePatientHistory;
use App\Filament\App\Resources\Patients\Resources\PatientHistories\Pages\EditPatientHistory;
use App\Models\AwaitingPatientEntry;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema as FormSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;

class WaitingWorkflowEditHistory extends EditPatientHistory
{
    public function form(FormSchema $schema): FormSchema
    {
        return $schema->components([TextInput::make('ConsultationFee')->numeric()]);
    }
}

class WaitingWorkflowCreateHistory extends CreatePatientHistory
{
    public function form(FormSchema $schema): FormSchema
    {
        return $schema->components([TextInput::make('ConsultationFee')->numeric()]);
    }
}

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    (require database_path('migrations/2025_12_29_111835_create_Patients_table.php'))->up();
    Schema::table('patients', function (Blueprint $table) {
        $table->uuid('DeletedBy')->nullable();
        $table->boolean('IsDeleted')->default(false);
    });
    (require database_path('migrations/2025_12_29_111835_create_PatientHistories_table.php'))->up();
    (require database_path('migrations/2026_03_26_000002_create_awaiting_patient_entries_table.php'))->up();
    $this->actingAs(new User(['Id' => (string) Str::uuid()]));
    Filament::setCurrentPanel('app');
    Filament::setTenant(new Clinic(['Id' => 1, 'ClinicUrl' => 'test-clinic', 'HiddenHistoryForms' => ['info']]));
    Filament::bootCurrentPanel();
    $this->travelTo(Carbon::parse('2026-12-21 10:00:00', config('app.timezone')));

    $this->patient = Patient::create(['ClinicId' => 1, 'FirstName' => 'Test']);
    $this->isWaiting = fn (): bool => AwaitingPatientEntry::query()
        ->where('ClinicId', 1)
        ->where('PatientId', $this->patient->Id)
        ->whereDate('QueueDate', now()->toDateString())
        ->exists();
});

afterEach(function () {
    $this->travelBack();
});

it('keeps a waiting patient in the queue when a history is created outside the pages', function () {
    AwaitingPatientEntry::addForClinicAndPatient(1, $this->patient->Id);

    $this->patient->patientHistories()->create();

    expect(($this->isWaiting)())->toBeTrue();
});

it('assistant: save and add to waiting on a new history keeps the patient waiting', function () {
    AwaitingPatientEntry::addForClinicAndPatient(1, $this->patient->Id);

    Livewire::test(WaitingWorkflowCreateHistory::class, ['parentRecord' => $this->patient])
        ->fillForm(['ConsultationFee' => 150])
        ->call('saveAndAddToWaiting')
        ->assertHasNoFormErrors();

    expect($this->patient->patientHistories()->count())->toBe(1)
        ->and((float) $this->patient->patientHistories()->first()->ConsultationFee)->toBe(150.0)
        ->and(($this->isWaiting)())->toBeTrue();
});

it('assistant: save and add to waiting adds a patient who was not waiting yet', function () {
    Livewire::test(WaitingWorkflowCreateHistory::class, ['parentRecord' => $this->patient])
        ->fillForm(['ConsultationFee' => 0])
        ->call('saveAndAddToWaiting')
        ->assertHasNoFormErrors();

    expect(($this->isWaiting)())->toBeTrue();
});

it('doctor: creating a history with plain save completes the visit', function () {
    AwaitingPatientEntry::addForClinicAndPatient(1, $this->patient->Id);

    Livewire::test(WaitingWorkflowCreateHistory::class, ['parentRecord' => $this->patient])
        ->fillForm(['ConsultationFee' => 0])
        ->call('saveAndEdit')
        ->assertHasNoFormErrors();

    expect($this->patient->patientHistories()->count())->toBe(1)
        ->and(($this->isWaiting)())->toBeFalse();
});

it('assistant: save and add to waiting on an existing history saves it and keeps the patient waiting', function () {
    $history = $this->patient->patientHistories()->create();
    AwaitingPatientEntry::addForClinicAndPatient(1, $this->patient->Id);

    Livewire::test(WaitingWorkflowEditHistory::class, ['parentRecord' => $this->patient, 'record' => $history->Id])
        ->fillForm(['ConsultationFee' => 200])
        ->callAction('addToWaitingList')
        ->assertHasNoFormErrors();

    expect((float) $history->fresh()->ConsultationFee)->toBe(200.0)
        ->and(($this->isWaiting)())->toBeTrue();
});

it('doctor: plain save on the history completes the visit and removes the patient from waiting', function () {
    $history = $this->patient->patientHistories()->create();
    AwaitingPatientEntry::addForClinicAndPatient(1, $this->patient->Id);

    Livewire::test(WaitingWorkflowEditHistory::class, ['parentRecord' => $this->patient, 'record' => $history->Id])
        ->fillForm(['ConsultationFee' => 300])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $history->fresh()->ConsultationFee)->toBe(300.0)
        ->and(($this->isWaiting)())->toBeFalse();
});

it('only removes the patient from today\'s queue, not other days or other patients', function () {
    $history = $this->patient->patientHistories()->create();
    $other = Patient::create(['ClinicId' => 1, 'FirstName' => 'Other']);
    AwaitingPatientEntry::addForClinicAndPatient(1, $this->patient->Id);
    AwaitingPatientEntry::addForClinicAndPatient(1, $this->patient->Id, now()->addDay());
    AwaitingPatientEntry::addForClinicAndPatient(1, $other->Id);

    Livewire::test(WaitingWorkflowEditHistory::class, ['parentRecord' => $this->patient, 'record' => $history->Id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(($this->isWaiting)())->toBeFalse()
        ->and(AwaitingPatientEntry::query()->where('PatientId', $this->patient->Id)->count())->toBe(1)
        ->and(AwaitingPatientEntry::query()->where('PatientId', $other->Id)->count())->toBe(1);
});

it('does not add the patient to waiting when saving fails validation', function () {
    $history = $this->patient->patientHistories()->create();

    Livewire::test(WaitingWorkflowEditHistory::class, ['parentRecord' => $this->patient, 'record' => $history->Id])
        ->fillForm(['ConsultationFee' => 'not a number'])
        ->callAction('addToWaitingList')
        ->assertHasFormErrors(['ConsultationFee']);

    expect(($this->isWaiting)())->toBeFalse();
});
