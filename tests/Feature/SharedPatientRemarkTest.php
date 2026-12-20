<?php

use App\Filament\App\Resources\Patients\Resources\PatientHistories\Pages\CreatePatientHistory;
use App\Filament\App\Resources\Patients\Resources\PatientHistories\Pages\EditPatientHistory;
use App\Filament\App\Resources\Patients\Resources\PatientHistories\Schemas\PatientHistoryForm;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\User;
use App\Support\PatientHistoryVisibility;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Schema as FormSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;

class SharedRemarkCreateHistory extends CreatePatientHistory
{
    public function form(FormSchema $schema): FormSchema
    {
        return $schema->components([PatientHistoryForm::patientRemarkField()]);
    }
}

class SharedRemarkEditHistory extends EditPatientHistory
{
    public function form(FormSchema $schema): FormSchema
    {
        return $schema->components(PatientHistoryVisibility::isVisible('info')
            ? [PatientHistoryForm::patientRemarkField(), Textarea::make('Note')]
            : []);
    }
}

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    (require database_path('migrations/2025_12_29_111835_create_Patients_table.php'))->up();
    (require database_path('migrations/2025_12_29_111835_create_PatientHistories_table.php'))->up();
    (require database_path('migrations/2026_03_26_000002_create_awaiting_patient_entries_table.php'))->up();
    Schema::table('patients', function (Blueprint $table) {
        $table->uuid('DeletedBy')->nullable();
        $table->boolean('IsDeleted')->default(false);
        $table->text('complain_of')->nullable();
    });
    $this->actingAs(new User(['Id' => (string) Str::uuid(), 'FirstName' => 'Test', 'LastName' => 'User']));
    Filament::setCurrentPanel('app');
    Filament::setTenant(new Clinic(['Id' => 1, 'ClinicUrl' => 'test-clinic', 'HiddenHistoryForms' => []]));
    Filament::bootCurrentPanel();
});

it('carries forward the latest non-empty active remark without rewriting old histories', function () {
    $patient = Patient::create(['ClinicId' => 1]);
    $older = $patient->patientHistories()->create(['Remark' => 'Older remark', 'CreatedDate' => '2026-12-01']);
    $patient->patientHistories()->create(['Remark' => 'Latest remark', 'CreatedDate' => '2026-12-02']);
    $patient->patientHistories()->create(['Remark' => ' ', 'CreatedDate' => '2026-12-03']);
    $deleted = $patient->patientHistories()->create(['Remark' => 'Deleted remark', 'CreatedDate' => '2026-12-04']);
    $deleted->delete();

    (require database_path('migrations/2026_12_20_000003_add_shared_remark_to_patients_table.php'))->up();

    expect($patient->fresh()->Remark)->toBe('Latest remark')
        ->and($older->fresh()->Remark)->toBe('Older remark');
});

it('shares remarks across create and edit pages and allows clearing without affecting another patient', function () {
    (require database_path('migrations/2026_12_20_000003_add_shared_remark_to_patients_table.php'))->up();
    $patient = Patient::create(['ClinicId' => 1, 'FirstName' => 'Test']);
    $other = Patient::create(['ClinicId' => 1, 'Remark' => 'Other patient remark']);

    Livewire::test(SharedRemarkCreateHistory::class, ['parentRecord' => $patient])
        ->fillForm(['patient_remark' => 'Shared remark'])
        ->call('create')
        ->assertHasNoFormErrors();
    expect($patient->fresh()->Remark)->toBe('Shared remark');
    Livewire::test(SharedRemarkCreateHistory::class, ['parentRecord' => $patient])
        ->assertFormSet(['patient_remark' => 'Shared remark']);
    $first = $patient->patientHistories()->sole();
    $second = $patient->patientHistories()->create();

    Livewire::test(SharedRemarkEditHistory::class, ['parentRecord' => $patient, 'record' => $second->Id])
        ->assertFormSet(['patient_remark' => 'Shared remark'])
        ->assertSee('background-color: #fee2e2', escape: false)
        ->fillForm(['patient_remark' => 'Updated shared remark'])
        ->call('save')
        ->assertHasNoFormErrors();

    Livewire::test(SharedRemarkEditHistory::class, ['parentRecord' => $patient, 'record' => $first->Id])
        ->assertFormSet(['patient_remark' => 'Updated shared remark'])
        ->fillForm(['patient_remark' => ''])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($patient->fresh()->Remark)->toBeNull()
        ->and($other->fresh()->Remark)->toBe('Other patient remark');

    Livewire::test(SharedRemarkEditHistory::class, ['parentRecord' => $patient, 'record' => $second->Id])
        ->assertFormSet(['patient_remark' => null]);
});

it('keeps the shared remark when the Info form is hidden', function () {
    (require database_path('migrations/2026_12_20_000003_add_shared_remark_to_patients_table.php'))->up();
    $patient = Patient::create(['ClinicId' => 1, 'FirstName' => 'Test', 'Remark' => 'Keep this remark']);
    $history = $patient->patientHistories()->create();
    Filament::getTenant()->HiddenHistoryForms = ['info'];

    Livewire::test(SharedRemarkEditHistory::class, ['parentRecord' => $patient, 'record' => $history->Id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($patient->fresh()->Remark)->toBe('Keep this remark');
});
