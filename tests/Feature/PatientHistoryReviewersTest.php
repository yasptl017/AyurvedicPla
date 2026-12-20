<?php

use App\Filament\App\Resources\Doctors\Pages\ManageDoctors;
use App\Filament\App\Resources\Patients\Pages\EditPatient;
use App\Filament\App\Resources\Patients\RelationManagers\HistoryRelationManager;
use App\Filament\App\Resources\Patients\Resources\PatientHistories\Pages\CreatePatientHistory;
use App\Filament\App\Resources\Patients\Resources\PatientHistories\Schemas\PatientHistoryForm;
use App\Models\Clinic;
use App\Models\ClinicDoctor;
use App\Models\Patient;
use App\Models\PatientHistory;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Schemas\Schema as FormSchema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

    Schema::create('doctors', function (Blueprint $table) {
        $table->increments('Id');
        $table->string('ClinicUrl');
        $table->softDeletes('DeletedDate');
    });
    DB::table('doctors')->insert([['ClinicUrl' => 'first'], ['ClinicUrl' => 'second']]);
    (require database_path('migrations/2026_12_20_000002_add_history_form_visibility_to_doctors_table.php'))->up();
    Schema::create('panchakarmas', function (Blueprint $table) {
        $table->id('Id');
        $table->string('Name');
    });
    (require database_path('migrations/2025_12_29_111835_create_PatientHistories_table.php'))->up();
    (require database_path('migrations/2026_12_20_000001_create_clinic_doctors_and_patient_history_reviewers_tables.php'))->up();

    $this->actingAs(new User(['Id' => (string) Str::uuid(), 'FirstName' => 'Test', 'LastName' => 'User']));
    Filament::setCurrentPanel('app');
    Filament::setTenant(Clinic::findOrFail(1));
    Filament::bootCurrentPanel();
});

it('manages doctors only in the current clinic', function () {
    DB::table('clinic_doctors')->insert(['clinic_id' => 2, 'name' => 'Another clinic', 'specialization' => 'Surgery']);

    $page = Livewire::test(ManageDoctors::class)
        ->assertDontSee('Another clinic')
        ->callAction('create', ['name' => 'Dr Patel', 'specialization' => 'Dermatology'])
        ->assertHasNoActionErrors();

    $doctor = ClinicDoctor::sole();
    expect($doctor->clinic_id)->toBe(1);

    $page->callAction(TestAction::make('edit')->table($doctor), ['name' => 'Dr Shah', 'specialization' => 'Pediatrics'])
        ->assertHasNoActionErrors()
        ->assertSee('Dr Shah')
        ->assertSee('Pediatrics')
        ->callAction(TestAction::make('delete')->table($doctor))
        ->assertHasNoActionErrors()
        ->assertDontSee('Dr Shah');

    expect($doctor->fresh()->trashed())->toBeTrue();
});

it('offers active doctors at the end of the create form and saves them with the new history', function () {
    $doctor = ClinicDoctor::create(['name' => 'Dr Shah', 'specialization' => 'Pediatrics']);
    ClinicDoctor::create(['name' => 'Former doctor', 'specialization' => 'Surgery'])->delete();

    $form = PatientHistoryForm::configure(FormSchema::make(new CreatePatientHistory)
        ->model(PatientHistory::class)
        ->statePath('data'));
    $components = $form->getComponents();
    $field = end($components);
    expect($field->getName())->toBe('reviewers')
        ->and($field->getOptions())->toBe([$doctor->id => 'Dr Shah (Pediatrics)']);

    $field->state([(string) $doctor->id]);
    $history = PatientHistory::withoutEvents(fn () => PatientHistory::create(['PatientId' => Str::uuid()]));
    $form->model($history);
    $field->saveRelationships();

    expect($history->reviewers->modelKeys())->toBe([$doctor->id]);
});

it('saves and clears reviewers per visit and rejects doctors outside the clinic', function () {
    // Only the tables read by the visit cards are needed from the legacy MySQL schema.
    Schema::create('patients', function (Blueprint $table) {
        $table->uuid('Id')->primary();
        $table->unsignedInteger('ClinicId');
        $table->text('complain_of')->nullable();
        $table->text('history_of')->nullable();
        $table->text('Remark')->nullable();
        $table->softDeletes('DeletedDate');
    });
    foreach (['diseases', 'symptoms', 'modernsymptoms'] as $name) {
        Schema::create($name, function (Blueprint $table) {
            $table->id('Id');
            $table->string('Name');
            $table->softDeletes('DeletedDate');
        });
    }
    foreach (['PatientHistoryDiseases', 'PatientHistorySymptoms', 'PatientHistoryModernSymptom', 'PatientHistoryPanchakarmas'] as $name) {
        (require database_path("migrations/2025_12_29_111835_create_{$name}_table.php"))->up();
    }
    foreach (['patienthistorymedicines', 'patienthistoryvitals', 'womenhistories', 'hetupariksas', 'astavidhyaparikshas', 'fungalinfections', 'rogapariksas', 'patient_records', 'sketches', 'image_captures', 'patient_files'] as $name) {
        Schema::create($name, function (Blueprint $table) {
            $table->id('Id');
            $table->uuid('PatientHistoryId');
            $table->uuid('patient_history_id');
            $table->text('Responses');
            $table->softDeletes('DeletedDate');
        });
    }

    DB::table('patients')->insert(['Id' => Str::uuid(), 'ClinicId' => 1]);
    $patient = Patient::sole();
    $first = PatientHistory::withoutEvents(fn () => $patient->patientHistories()->create());
    $second = PatientHistory::withoutEvents(fn () => $patient->patientHistories()->create());
    $one = ClinicDoctor::create(['name' => 'Dr Patel', 'specialization' => 'Dermatology']);
    $two = ClinicDoctor::create(['name' => 'Dr Shah', 'specialization' => 'Pediatrics']);
    $outside = DB::table('clinic_doctors')->insertGetId(['clinic_id' => 2, 'name' => 'Outside', 'specialization' => 'Surgery']);
    $edit = fn (PatientHistory $history) => TestAction::make('editReviewers')->arguments(['historyId' => $history->Id]);

    $page = Livewire::test(HistoryRelationManager::class, ['ownerRecord' => $patient, 'pageClass' => EditPatient::class])
        ->assertSee('Add reviewers')
        ->callAction($edit($first), ['reviewers' => [$one->id, $two->id]])
        ->assertHasNoActionErrors()
        ->assertSee('Dr Patel (Dermatology)')
        ->assertSee('Dr Shah (Pediatrics)')
        ->callAction($edit($second), ['reviewers' => [$two->id]])
        ->assertHasNoActionErrors();

    expect($first->reviewers->modelKeys())->toEqualCanonicalizing([$one->id, $two->id])
        ->and($second->reviewers->modelKeys())->toBe([$two->id]);

    $one->delete();
    $page->mountAction($edit($first))
        ->assertActionDataSet(['reviewers' => [(string) $one->id, (string) $two->id]])
        ->unmountAction()
        ->callAction($edit($second), ['reviewers' => []])
        ->assertHasNoActionErrors()
        ->callAction($edit($second), ['reviewers' => [$one->id]])
        ->assertHasActionErrors()
        ->unmountAction()
        ->callAction($edit($second), ['reviewers' => [$outside]])
        ->assertHasActionErrors();

    expect($first->fresh()->reviewers->modelKeys())->toEqualCanonicalizing([$one->id, $two->id])
        ->and($second->fresh()->reviewers)->toBeEmpty();
});
