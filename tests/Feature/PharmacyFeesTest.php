<?php

use App\Enums\PaymentMode;
use App\Filament\App\Widgets\Pharmarcy;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\PatientHistory;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;

it('shows fees for each visit and edits only the selected history', function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    foreach (['Patients', 'PatientHistories', 'PatientHistoryMedicines', 'PatientHistoryDiseases', 'PatientHistorySymptoms'] as $name) {
        (require database_path("migrations/2025_12_29_111835_create_{$name}_table.php"))->up();
    }
    foreach (['diseases', 'symptoms'] as $name) {
        Schema::create($name, function (Blueprint $table) {
            $table->increments('Id');
            $table->string('Name');
            $table->softDeletes('DeletedDate');
        });
    }
    Schema::table('patients', function (Blueprint $table) {
        $table->uuid('DeletedBy')->nullable();
        $table->boolean('IsDeleted')->default(false);
    });
    (require database_path('migrations/2026_12_13_214134_add_fee_payment_modes_to_patienthistories_table.php'))->up();

    $this->actingAs(new User(['Id' => (string) Str::uuid()]));
    Filament::setCurrentPanel('app');
    Filament::setTenant(new Clinic(['Id' => 1, 'ClinicUrl' => 'test-clinic']));
    Filament::bootCurrentPanel();

    $patient = Patient::create(['ClinicId' => 1, 'FirstName' => 'Test', 'LastName' => 'Patient']);
    $older = PatientHistory::withoutEvents(fn () => $patient->patientHistories()->create(['CreatedDate' => '2026-12-19 09:00:00']));
    $newer = PatientHistory::withoutEvents(fn () => $patient->patientHistories()->create(['CreatedDate' => '2026-12-20 09:00:00']));
    $deleted = PatientHistory::withoutEvents(fn () => $patient->patientHistories()->create(['CreatedDate' => '2026-12-20 10:00:00']));
    $deleted->delete();
    $otherPatient = Patient::withoutEvents(fn () => Patient::create([
        'ClinicId' => 2, 'FirstName' => 'Other', 'CreatedBy' => Str::uuid(), 'ModifiedBy' => Str::uuid(),
    ]));
    $otherHistory = PatientHistory::withoutEvents(fn () => $otherPatient->patientHistories()->create());

    $older->update(['ConsultationFee' => 275.50, 'MedicinesFee' => 840.25]);

    $page = Livewire::test(Pharmarcy::class)
        ->assertCanSeeTableRecords([$newer, $older], inOrder: true)
        ->assertCanNotSeeTableRecords([$deleted, $otherHistory])
        ->assertSee('275.50')
        ->assertSee('840.25')
        ->assertSee('Edit Fees')
        ->assertDontSee('Add Fees')
        ->mountAction(TestAction::make('editFees')->table($older))
        ->assertActionDataSet(['ConsultationFee' => 275.50, 'MedicinesFee' => 840.25])
        ->unmountAction()
        ->callAction(TestAction::make('editFees')->table($newer), [
            'ConsultationFee' => 150.75,
            'MedicinesFee' => 725.50,
            'ConsultationFeePaymentMode' => PaymentMode::Cash->value,
            'MedicinesFeePaymentMode' => PaymentMode::Online->value,
        ])
        ->assertHasNoActionErrors()
        ->assertSee('150.75')
        ->assertSee('725.50');

    expect((float) $older->fresh()->ConsultationFee)->toBe(275.50)
        ->and((float) $older->fresh()->MedicinesFee)->toBe(840.25)
        ->and((float) $newer->fresh()->ConsultationFee)->toBe(150.75)
        ->and((float) $newer->fresh()->MedicinesFee)->toBe(725.50);
});
