<?php

use App\Filament\App\Resources\Patients\Pages\ListPatients;
use App\Filament\App\Resources\Patients\Resources\PatientHistories\Pages\EditPatientHistory;
use App\Filament\App\Resources\Patients\Tables\PatientsTable;
use App\Filament\App\Widgets\AwaitingPatient;
use App\Models\AwaitingPatientEntry;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PatientHistory;
use App\Models\User;
use App\Support\AwaitingPatientColors;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema as FormSchema;
use Filament\Tables\Table;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;

class WaitingActivityEditHistory extends EditPatientHistory
{
    public function form(FormSchema $schema): FormSchema
    {
        return $schema->components([
            Section::make('Examination')->relationship('fungalInfection')->schema([TextInput::make('Since')]),
        ]);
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
    (require database_path('migrations/2026_12_13_222138_create_fungalinfections_table.php'))->up();
    $this->actingAs(new User(['Id' => (string) Str::uuid()]));
    Filament::setCurrentPanel('app');
    Filament::setTenant(new Clinic(['Id' => 1, 'ClinicUrl' => 'test-clinic', 'HiddenHistoryForms' => ['info']]));
    Filament::bootCurrentPanel();
    $this->travelTo(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));
});

afterEach(function () {
    $this->travelBack();
});

it('classifies all four cases consistently on both patient lists', function () {
    $create = fn () => Patient::create(['ClinicId' => 1, 'FirstName' => 'Test']);
    $history = fn ($patient, $created, $modified = null) => PatientHistory::withoutEvents(fn () => $patient->patientHistories()->create([
        'CreatedDate' => $created, 'ModifiedDate' => $modified ?? $created,
    ]));
    $new = $create();
    $newToday = $create();
    $history($newToday, '2026-12-20 00:00:00');
    $returning = $create();
    $history($returning, '2026-12-19 23:59:59');
    $returningEdited = $create();
    $history($returningEdited, '2026-12-01 09:00:00', '2026-12-20 00:00:00');
    $returningNewEntry = $create();
    $history($returningNewEntry, '2026-12-01 09:00:00');
    $history($returningNewEntry, '2026-12-20 09:00:00');
    // Deleted histories must not turn a new patient into a returning patient.
    $history($new, '2026-12-01 09:00:00')->delete();

    $cases = [
        [$new, 'new_without_history'],
        [$newToday, 'new_with_history_today'],
        [$returning, 'returning_without_activity'],
        [$returningEdited, 'returning_with_activity'],
        [$returningNewEntry, 'returning_with_activity'],
    ];
    $table = PatientsTable::configure(Table::make(new ListPatients));
    foreach ($cases as [$patient, $category]) {
        AwaitingPatientEntry::addForClinicAndPatient(1, $patient->Id);
        $loaded = AwaitingPatientColors::withHistoryActivity(Patient::query())->findOrFail($patient->Id);
        expect(AwaitingPatientColors::category($loaded))->toBe($category);
        $loaded->active_awaiting_count = 1;
        expect($table->getRecordClasses($loaded))->toBe(['waiting-'.str_replace('_', '-', $category)]);
        $loaded->active_awaiting_count = 0;
        expect($table->getRecordClasses($loaded))->toBe([]);
    }
    $otherPatient = Patient::create(['ClinicId' => 2, 'FirstName' => 'Other clinic']);
    $otherEntry = AwaitingPatientEntry::addForClinicAndPatient(2, $otherPatient->Id);
    Livewire::test(AwaitingPatient::class)
        ->assertSee('waiting-new-without-history')
        ->assertSee('waiting-new-with-history-today')
        ->assertSee('waiting-returning-without-activity')
        ->assertSee('waiting-returning-with-activity')
        ->assertCanNotSeeTableRecords([$otherEntry]);

    $this->travelTo(now()->addDay());
    $loaded = AwaitingPatientColors::withHistoryActivity(Patient::query())->findOrFail($newToday->Id);
    expect(AwaitingPatientColors::category($loaded))->toBe('returning_without_activity');
});

it('counts a saved individual history section as activity without changing the visit date', function () {
    $this->travelTo(now()->subDay());
    $patient = Patient::create(['ClinicId' => 1, 'FirstName' => 'Test']);
    $history = $patient->patientHistories()->create();
    $history->fungalInfection()->create(['Since' => 'Yesterday']);
    $created = $history->CreatedDate->toDateTimeString();
    $this->travelTo(now()->addDay());
    $category = fn () => AwaitingPatientColors::category(AwaitingPatientColors::withHistoryActivity(Patient::query())->findOrFail($patient->Id));
    expect($category())->toBe('returning_without_activity');

    Livewire::test(WaitingActivityEditHistory::class, ['parentRecord' => $patient, 'record' => $history->Id])
        ->fillForm(['fungalInfection.Since' => 'Updated today'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($history->fungalInfection()->first()->Since)->toBe('Updated today')
        ->and($history->fresh()->CreatedDate->toDateTimeString())->toBe($created)
        ->and($category())->toBe('returning_with_activity');
});
