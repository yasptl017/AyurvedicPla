<?php

namespace App\Filament\App\Pages;

use App\Models\Clinic;
use App\Support\PatientHistoryVisibility;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * @property-read Schema $form
 */
class Visibility extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEye;

    protected static string|UnitEnum|null $navigationGroup = 'Management';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.app.pages.visibility';

    public ?array $data = [];

    public function mount(): void
    {
        $this->getClinic();
        $forms = [];
        foreach (PatientHistoryVisibility::FORMS as $key => $label) {
            $forms[$key] = PatientHistoryVisibility::isVisible($key);
        }

        $this->form->fill(['forms' => $forms]);
    }

    public function form(Schema $schema): Schema
    {
        $fields = [];
        foreach (PatientHistoryVisibility::FORMS as $key => $label) {
            $fields[] = Toggle::make("forms.{$key}")->label($label)->default(true);
        }

        return $schema->statePath('data')->components([
            Section::make('Patient history forms')
                ->description('Choose which forms appear for this clinic. Turn a switch on to show the form. Hiding a form preserves its saved data.')
                ->schema($fields)
                ->columns(2),
        ]);
    }

    public function save(): void
    {
        $forms = $this->form->getState()['forms'];
        $hidden = array_values(array_filter(
            array_keys(PatientHistoryVisibility::FORMS),
            fn (string $key): bool => ! ($forms[$key] ?? true),
        ));

        $this->getClinic()->update(['HiddenHistoryForms' => $hidden]);

        Notification::make()->success()->title('Visibility settings saved')->send();
    }

    protected function getClinic(): Clinic
    {
        $clinic = Filament::getTenant();
        abort_unless($clinic instanceof Clinic, 404);

        return $clinic;
    }
}
