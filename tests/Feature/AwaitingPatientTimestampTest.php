<?php

use App\Filament\App\Widgets\AwaitingPatient;
use App\Models\AwaitingPatientEntry;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('shows the latest waiting timestamp when a patient returns after a visit', function (string $returnDate) {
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
    Filament::setTenant(new Clinic(['Id' => 1, 'ClinicUrl' => 'test-clinic']));
    Filament::bootCurrentPanel();

    $this->travelTo(Carbon::parse('2026-12-20 09:10:00', config('app.timezone')));
    $patient = Patient::create([
        'ClinicId' => 1,
        'FirstName' => 'Test',
        'LastName' => 'Patient',
        'Gender' => 'Male',
        'CreatedBy' => Str::uuid(),
        'ModifiedBy' => Str::uuid(),
    ]);
    $original = AwaitingPatientEntry::addForClinicAndPatient(1, $patient->Id);

    Livewire::test(AwaitingPatient::class)
        ->assertSee('Awaiting Since')
        ->assertSee('20/12/2026 09:10 AM');

    $this->travelTo(Carbon::parse('2026-12-20 10:00:00', config('app.timezone')));
    // The main doctor's Save on the history completes the visit (see PatientHistoryWaitingWorkflowTest).
    AwaitingPatientEntry::removeForClinicAndPatientOnDate(1, $patient->Id);
    expect($original->fresh()->trashed())->toBeTrue();

    $this->travelTo(Carbon::parse($returnDate, config('app.timezone')));
    $latest = AwaitingPatientEntry::addForClinicAndPatient(1, $patient->Id);

    expect($latest->Id)->not->toBe($original->Id)
        ->and(AwaitingPatientEntry::count())->toBe(1);

    Livewire::test(AwaitingPatient::class)
        ->assertCanSeeTableRecords([$latest])
        ->assertSee(now()->format('d/m/Y h:i A'))
        ->assertDontSee('20/12/2026 09:10 AM');

    $this->travelBack();
})->with([
    'second visit on the same day' => '2026-12-20 14:35:00',
    'visit on the next day' => '2026-12-21 11:45:00',
]);
