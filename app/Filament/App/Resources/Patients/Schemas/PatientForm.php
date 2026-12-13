<?php

namespace App\Filament\App\Resources\Patients\Schemas;

use App\Models\MainPrakrutiBodyPartOrFood;
use App\Models\Patient;
use emmanpbarrameda\FilamentTakePictureField\Forms\Components\TakePicture;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class PatientForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('FirstName')->required(),
                TextInput::make('MiddleName'),
                TextInput::make('LastName')->required(),
                TextInput::make('Weight')
                    ->numeric(),
                TextInput::make('MobileNo'),
                TextArea::make('Address')->columnSpan(2),
                Select::make('consultation_fees_type')
                    ->label('Consultation Fees')
                    ->options([
                        'Full' => 'Full',
                        'Half' => 'Half',
                        'Free' => 'Free',
                    ])
                    ->default('Full')
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (string $state, Set $set): void {
                        if ($state === 'Free') {
                            $set('consultation_fees_amount', 0);
                        }
                    }),
                TextInput::make('consultation_fees_amount')
                    ->label('Consultation Fees Amount')
                    ->numeric()
                    ->minValue(0)
                    ->placeholder('0')
                    ->formatStateUsing(fn (mixed $state): mixed => (float) $state > 0 ? $state : null)
                    ->dehydrateStateUsing(fn (mixed $state): float => (float) ($state ?? 0))
                    ->disabled(fn (Get $get): bool => $get('consultation_fees_type') === 'Free')
                    ->dehydrated(),
                DatePicker::make('BirthDate')
                    ->displayFormat('d/m/Y')
                    ->format('Y-m-d')
                    ->native(false),
                TextInput::make('Email')->email(),
                TextInput::make('OtherIdNumber'),
                Radio::make('Gender')->options([
                    'male' => 'Male', 'female' => 'Female', 'others' => 'Others',
                ])->columns(3),
                TakePicture::make('Image')
                    ->label('Patient Image')
                    ->disk('public')
                    ->visibility('public')
                    ->showCameraSelector()
                    ->aspect('16:9')
                    ->imageQuality(80)
                    ->shouldDeleteOnEdit(false)
                    ->formatStateUsing(fn (?string $state, ?Patient $record): ?string => static::getPatientImagePreviewState($state, $record))
                    ->mutateDehydratedStateUsing(fn (?string $state, ?Patient $record): ?string => static::restorePatientImageState($state, $record)),

                Textarea::make('history_of')
                    ->label('History of'),

                Section::make('Prakruti Analysis')
                    ->columnSpanFull()
                    ->relationship('prakruti')
                    ->headerActions([
                        Action::make('printPrakruti')
                            ->label('PDF')
                            ->icon('heroicon-o-document-text')
                            ->color('gray')
                            ->visible(fn (mixed $livewire): bool => (bool) static::resolveOwnerPatientId($livewire))
                            ->url(fn (mixed $livewire): string => route('patient.print-prakruti', static::resolveOwnerPatientId($livewire)))
                            ->openUrlInNewTab(),

                        // THE MODAL ACTION
                        Action::make('openCalculator')
                            ->label('Run Calculator')
                            ->icon('heroicon-o-calculator')
                            ->modalHeading('Prakruti Assessment')
                            ->modalWidth(Width::MaxContent) // Wide modal for the radio buttons
                            ->form(static::getPrakrutiCalculationSchema()) // The Radio buttons
                            ->fillForm(fn (Get $get): array => $get('prakruti.Responses') ?? [])
                            ->action(function (array $data, Set $set) {
                                static::calculateAndSetResults($data, $set);
                            }),
                    ])
                    ->schema([
                        Hidden::make('Responses'),
                        Grid::make(7)
                            ->schema([
                                TextInput::make('VatCount')->label('Vata Count')->readOnly()->default(0),
                                TextInput::make('PitCount')->label('Pitta Count')->readOnly()->default(0),
                                TextInput::make('KufCount')->label('Kapha Count')->readOnly()->default(0),

                                TextInput::make('VatPercentage')->label('Vata %')->readOnly()->suffix('%')->default(0),
                                TextInput::make('PitPercentage')->label('Pitta %')->readOnly()->suffix('%')->default(0),
                                TextInput::make('KufPercentage')->label('Kapha %')->readOnly()->suffix('%')->default(0),

                                TextInput::make('Total')->readOnly()->default(0),
                            ]),
                    ]),

            ])->columns(3);
    }

    protected static function getPatientImagePreviewState(?string $state, ?Patient $record): ?string
    {
        if (blank($state) || ! $record?->exists) {
            return $state;
        }

        if (Str::startsWith($state, 'data:image/')) {
            return $state;
        }

        return static::getPatientImagePreviewUrl($record) ?? $state;
    }

    protected static function restorePatientImageState(?string $state, ?Patient $record): ?string
    {
        if (blank($state) || ! $record?->exists) {
            return $state;
        }

        $previewUrl = static::getPatientImagePreviewUrl($record);

        if ($previewUrl && $state === $previewUrl) {
            return $record->getRawOriginal('Image') ?: $record->Image;
        }

        return $state;
    }

    protected static function getPatientImagePreviewUrl(?Patient $record): ?string
    {
        if (! $record?->exists || ! Route::has('patient.images.view')) {
            return null;
        }

        return route('patient.images.view', ['record' => $record]);
    }

    /**
     * Resolves the Patient being edited from the owning Livewire page, regardless
     * of which relationship-scoped Section the calling Action lives in (Filament
     * injects the related model, e.g. PatientPrakruti, as $record in that context).
     */
    protected static function resolveOwnerPatientId(mixed $livewire): ?string
    {
        if (! method_exists($livewire, 'getRecord')) {
            return null;
        }

        $record = $livewire->getRecord();

        return $record instanceof Patient && $record->exists ? $record->Id : null;
    }

    public static function getPrakrutiCalculationSchema(): array
    {
        $fieldsets = MainPrakrutiBodyPartOrFood::query()
            ->with(['bodyPartOrFood', 'mainPrakruti'])
            ->get()
            ->groupBy('bodyPartOrFood.Name')
            ->map(function ($items, $groupName) {
                return Fieldset::make($groupName)
                    ->schema([
                        Radio::make($groupName)
                            ->hiddenLabel()
                            ->options(
                                $items->mapWithKeys(function ($item) {
                                    return [$item->Id => "({$item->mainPrakruti->Name}) $item->Symptoms"];
                                })->toArray()
                            ),
                    ])
                    ->columnSpan(1);
            })
            ->values()
            ->toArray();

        // 2. Wrap all those fieldsets in a Grid
        return [
            Grid::make([
                'default' => 1,
                'md' => 2,
            ])
                ->schema($fieldsets),
        ];
    }

    /**
     * This processes the modal data and updates the main form fields
     */
    protected static function calculateAndSetResults(array $data, Set $set): void
    {
        // Persist the raw selections so the calculator can be re-opened with
        // previous answers pre-filled, and so the PDF can show ticked options.
        $set('prakruti.Responses', $data);

        // 1. Get selected option IDs from modal data
        $selectedIds = array_filter(array_values($data));

        $counts = ['Vata' => 0, 'Pitta' => 0, 'Kapha' => 0];

        if (! empty($selectedIds)) {
            // 2. Query Doshas
            $prakrutiMap = MainPrakrutiBodyPartOrFood::query()
                ->whereIn('Id', $selectedIds)
                ->with('mainPrakruti')
                ->get();

            foreach ($prakrutiMap as $item) {
                $name = $item->mainPrakruti->Name ?? '';
                if (stripos($name, 'VAT') !== false) {
                    $counts['Vata']++;
                } elseif (stripos($name, 'PIT') !== false) {
                    $counts['Pitta']++;
                } elseif (stripos($name, 'KAF') !== false || stripos($name, 'Kapha') !== false) {
                    $counts['Kapha']++;
                }
            }
        }

        $total = array_sum($counts);

        // 3. SET the values on the main form
        // Since this Action is inside the 'prakruti' relationship section,
        // $set points directly to the related model's fields.
        $set('prakruti.VatCount', $counts['Vata']);
        $set('prakruti.PitCount', $counts['Pitta']);
        $set('prakruti.KufCount', $counts['Kapha']);
        $set('prakruti.Total', $total);
        $set('prakruti.VatPercentage', $total > 0 ? (int) round(($counts['Vata'] / $total) * 100) : 0);
        $set('prakruti.PitPercentage', $total > 0 ? (int) round(($counts['Pitta'] / $total) * 100) : 0);
        $set('prakruti.KufPercentage', $total > 0 ? (int) round(($counts['Kapha'] / $total) * 100) : 0);
    }
}
