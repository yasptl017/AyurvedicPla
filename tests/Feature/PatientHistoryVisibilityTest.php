<?php

use App\Filament\App\Pages\Visibility;
use App\Filament\App\Resources\Patients\Resources\PatientHistories\Pages\EditPatientHistory;
use App\Filament\App\Resources\Patients\Resources\PatientHistories\Schemas\PatientHistoryForm;
use App\Models\Clinic;
use App\Models\FungalInfection;
use App\Models\PatientHistory;
use App\Models\User;
use App\Support\AwaitingPatientColors;
use App\Support\PatientHistoryVisibility;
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
        $table->dateTime('CreatedDate')->nullable();
        $table->dateTime('ModifiedDate')->nullable();
        $table->uuid('ModifiedBy')->nullable();
        $table->softDeletes('DeletedDate');
    });
    (require database_path('migrations/2026_12_20_000002_add_history_form_visibility_to_doctors_table.php'))->up();
    (require database_path('migrations/2026_12_20_000004_add_awaiting_patient_colors_to_doctors_table.php'))->up();
    DB::table('doctors')->insert([['ClinicUrl' => 'first'], ['ClinicUrl' => 'second']]);
    Schema::create('panchakarmas', function (Blueprint $table) {
        $table->id('Id');
        $table->string('Name');
    });

    $this->actingAs(new User(['Id' => (string) Str::uuid(), 'FirstName' => 'Test', 'LastName' => 'User']));
    Filament::setCurrentPanel('app');
    Filament::setTenant(Clinic::findOrFail(1));
    Filament::bootCurrentPanel();
});

it('lists every history form and saves visibility for the current clinic', function () {
    $page = Livewire::test(Visibility::class);
    foreach (PatientHistoryVisibility::FORMS as $key => $label) {
        $page->assertSee($label)->assertFormSet(["forms.{$key}" => true]);
    }

    $page->fillForm(['forms.vital' => false, 'forms.patient_files' => false])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(Clinic::find(1)->HiddenHistoryForms)->toBe(['vital', 'patient_files'])
        ->and(Clinic::find(2)->HiddenHistoryForms)->toBeNull();

    Filament::setTenant(Clinic::findOrFail(1));
    Livewire::test(Visibility::class)
        ->assertFormSet(['forms.vital' => false, 'forms.patient_files' => false])
        ->fillForm(['forms.vital' => true, 'forms.patient_files' => true])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(Clinic::find(1)->HiddenHistoryForms)->toBe([]);
});

it('saves four independent waiting colours only for the current clinic', function () {
    $page = Livewire::test(Visibility::class);
    foreach (AwaitingPatientColors::DEFAULTS as $key => $color) {
        $page->assertFormSet(["awaiting_colors.{$key}" => $color]);
    }
    $colors = array_combine(array_keys(AwaitingPatientColors::DEFAULTS), ['#112233', '#445566', '#778899', '#aabbcc']);
    $page->fillForm(['awaiting_colors' => $colors])->call('save')->assertHasNoFormErrors();
    expect(Clinic::find(1)->AwaitingPatientColors)->toBe($colors)
        ->and(Clinic::find(2)->AwaitingPatientColors)->toBeNull();

    Filament::setTenant(Clinic::findOrFail(1));
    Livewire::test(Visibility::class)->assertFormSet(['awaiting_colors' => $colors]);
    expect(AwaitingPatientColors::tableAttributes()['style'])->toContain('--waiting-returning-with-activity: #aabbcc');

    $page->fillForm(['awaiting_colors.new_without_history' => 'red; display:none'])
        ->call('save')->assertHasFormErrors(['awaiting_colors.new_without_history']);
    expect(Clinic::find(1)->AwaitingPatientColors)->toBe($colors);
});

it('omits hidden tabs from history forms and restores them when shown', function () {
    $tabLabels = function (): array {
        $schema = PatientHistoryForm::configure(FormSchema::make(new EditPatientHistory)->model(PatientHistory::class));
        $tabs = $schema->getComponents(withHidden: true)[0];

        return array_map(fn ($tab) => $tab->getLabel(), $tabs->getChildSchema()->getComponents());
    };

    expect($tabLabels())->toBe(array_values(PatientHistoryVisibility::FORMS));
    foreach (PatientHistoryVisibility::FORMS as $key => $label) {
        Filament::getTenant()->HiddenHistoryForms = [$key];
        expect($tabLabels())->not->toContain($label)->toHaveCount(11);
    }
    Filament::getTenant()->HiddenHistoryForms = [];
    expect($tabLabels())->toBe(array_values(PatientHistoryVisibility::FORMS));
});

it('preserves saved examination data when all forms are hidden and the history is saved', function () {
    (require database_path('migrations/2025_12_29_111835_create_PatientHistories_table.php'))->up();
    (require database_path('migrations/2026_12_13_222138_create_fungalinfections_table.php'))->up();
    (require database_path('migrations/2026_12_20_000001_create_clinic_doctors_and_patient_history_reviewers_tables.php'))->up();

    $history = PatientHistory::withoutEvents(fn () => PatientHistory::create(['PatientId' => Str::uuid(), 'Note' => 'Keep note']));
    $examination = $history->fungalInfection()->create(['Since' => 'Two weeks', 'Remark' => 'Keep examination']);
    Filament::getTenant()->HiddenHistoryForms = array_keys(PatientHistoryVisibility::FORMS);

    $page = new EditPatientHistory;
    $page->record = $history;
    $form = PatientHistoryForm::configure(FormSchema::make($page)->model($history)->statePath('data'));
    $form->fill($history->attributesToArray());
    $data = $form->getState();
    $history->update($data);
    $form->saveRelationships();

    expect($history->fresh()->Note)->toBe('Keep note')
        ->and(FungalInfection::findOrFail($examination->Id)->Remark)->toBe('Keep examination')
        ->and(FungalInfection::count())->toBe(1);
});
