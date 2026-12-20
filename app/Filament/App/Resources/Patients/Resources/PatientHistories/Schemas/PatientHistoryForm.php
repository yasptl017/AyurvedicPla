<?php

namespace App\Filament\App\Resources\Patients\Resources\PatientHistories\Schemas;

use App\Models\Anupana;
use App\Models\ClinicDoctor;
use App\Models\Disease;
use App\Models\DiseaseType;
use App\Models\DiseaseTypeMedicine;
use App\Models\Medicine;
use App\Models\MedicineForm;
use App\Models\ModernSymptom;
use App\Models\Panchakarma;
use App\Models\Patient;
use App\Models\PatientHistory;
use App\Models\RogaPariksa;
use App\Models\TimeOfAdministration;
use App\Support\AppointmentAvailability;
use App\Support\PatientHistoryVisibility;
use Closure;
use emmanpbarrameda\FilamentTakePictureField\Forms\Components\TakePicture;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Saade\FilamentAutograph\Forms\Components\SignaturePad;

class PatientHistoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Tabs::make('Tabs')->schema(fn (): array => array_values(array_intersect_key([
                    'info' => Tabs\Tab::make('Info')
                        ->badge(fn (?PatientHistory $record) => $record?->prescriptions()->exists() ? '●' : null)
                        ->badgeColor('danger')
                        ->schema(function (?PatientHistory $record) {
                            $globalAnupanas = Anupana::query()->whereNotNull('NameGujarati')->pluck('NameGujarati', 'Id')->filter();
                            $globalTimeOfAdministrations = TimeOfAdministration::query()->whereNotNull('NameGujarati')->pluck('NameGujarati', 'Id')->filter();
                            $globalMedicineForms = MedicineForm::query()->pluck('Name', 'Id')->filter();

                            return [
                                Grid::make(2)
                                    ->columnSpanFull()
                                    ->schema([
                                        Textarea::make('patient_complain_of')
                                            ->label('Complain Of')
                                            ->afterStateHydrated(function ($component) use ($record) {
                                                if ($component->getState() !== null) {
                                                    return;
                                                }

                                                $patientId = $record?->PatientId ?? request()->route('patient');

                                                if (! $patientId) {
                                                    return;
                                                }

                                                $component->state(
                                                    Patient::query()->where('Id', $patientId)->value('complain_of')
                                                );
                                            })
                                            ->dehydrated(false)
                                            ->rows(2),

                                        Textarea::make('patient_history_of')
                                            ->label('History Of')
                                            ->afterStateHydrated(function ($component) use ($record) {
                                                $patientId = $record?->PatientId ?? request()->route('patient');

                                                if (! $patientId) {
                                                    return;
                                                }

                                                $component->state(
                                                    Patient::query()->where('Id', $patientId)->value('history_of')
                                                );
                                            })
                                            ->disabled()
                                            ->dehydrated(false)
                                            ->rows(2),
                                    ]),

                                Select::make('diseases')
                                    ->columnSpanFull()
                                    ->multiple()
                                    ->extraAlpineAttributes([
                                        'x-init' => <<<'JS'
                                            $watch('state', (value, previous) => {
                                                if ((value ?? []).length > (previous ?? []).length && select?.isOpen) {
                                                    $nextTick(() => {
                                                        select.closeDropdown()
                                                        select.selectButton.focus()
                                                    })
                                                }
                                            })
                                            JS,
                                    ])
                                    ->relationship(
                                        name: 'diseases',
                                        titleAttribute: 'Name',
                                        modifyQueryUsing: fn ($query) => $query->select(['diseases.Id', 'diseases.Name'])
                                    )
                                    ->preload()
                                    ->searchable()
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        $data = self::getDiseaseTypesData($state);
                                        $set('diseases_types_display', $data);
                                        $set('symptoms', []);
                                    }),

                                Placeholder::make('disease_information_display')
                                    ->hiddenLabel()
                                    ->label('')
                                    ->dehydrated(false)
                                    ->content(function (Get $get) {
                                        $ids = $get('diseases') ?? [];

                                        $diseases = Disease::whereIn('Id', $ids)->get();

                                        return view('diseases', [
                                            'diseases' => $diseases,
                                        ]);
                                    })
                                    ->columnSpanFull(),

                                Select::make('symptoms')
                                    ->multiple()
                                    ->relationship('symptoms', 'Name', modifyQueryUsing: fn ($query, Get $get) => $query
                                        ->whereHas('diseaseTypes', fn ($q) => $q->whereIn('diseaseId', $get('diseases'))
                                        )
                                        ->distinct()
                                        ->select(['symptoms.Id', 'symptoms.Name'])
                                    )
                                    ->columnSpan(2)
                                    ->preload(),
                                Select::make('modern_symptoms')
                                    ->relationship(
                                        name: 'modernSymptoms',
                                        titleAttribute: 'Name',
                                        modifyQueryUsing: fn ($query) => $query
                                            ->select(['modernsymptoms.Id', 'modernsymptoms.Name'])
                                            ->orderBy('Name'),
                                    )
                                    ->multiple()
                                    ->searchable(['Name'])
                                    ->preload()
                                    ->optionsLimit(150)
                                    ->createOptionForm([
                                        TextInput::make('Name')->required(),
                                        Textarea::make('Description'),
                                    ])
                                    ->createOptionUsing(function (array $data): string {
                                        $name = trim((string) ($data['Name'] ?? ''));

                                        $modernSymptom = ModernSymptom::query()
                                            ->whereRaw('LOWER(Name) = ?', [Str::lower($name)])
                                            ->first();

                                        if (! $modernSymptom) {
                                            $modernSymptom = ModernSymptom::create([
                                                'Name' => $name,
                                                'Description' => filled($data['Description'] ?? null) ? $data['Description'] : null,
                                                'IsPrivate' => false,
                                            ]);
                                        }

                                        return (string) $modernSymptom->Id;
                                    }),
                                Repeater::make('diseases_types_display')
                                    ->hiddenLabel()
                                    ->dehydrated(false)
                                    ->deletable(false)
                                    ->addable(false)
                                    ->cloneable(false)
                                    ->reorderable(false)
                                    ->columns(8)
                                    ->columnSpanFull()
                                    ->default([])
                                    ->table([
                                        Repeater\TableColumn::make('Disease')->alignStart(),
                                        Repeater\TableColumn::make('Medicine')->alignStart(),
                                        Repeater\TableColumn::make('Disease Type')->alignStart(),
                                        Repeater\TableColumn::make('Symptoms')->alignStart(),
                                    ])
                                    ->afterStateHydrated(function (Get $get, Set $set) {
                                        $diseases = $get('diseases');
                                        if (! empty($diseases)) {
                                            $set('diseases_types_display', self::getDiseaseTypesData($diseases));
                                        }
                                    })
                                    ->schema(fn (Get $get, Set $set) => [
                                        Hidden::make('type_name'),
                                        Hidden::make('description'),
                                        Placeholder::make('disease')
                                            ->label('Disease'),
                                        Actions::make([
                                            Action::make('manage_medicines')
                                                ->label('Meds')
                                                ->icon('hugeicons-medicine-02')
                                                ->color('primary')
                                                ->modal()
                                                ->schema(fn (Get $get) => [
                                                    Actions::make([
                                                        Action::make('add_medicine')
                                                            ->label('Add Medicine')
                                                            ->icon('heroicon-o-plus')
                                                            ->color('success')
                                                            ->button()
                                                            ->modal()
                                                            ->modalHeading(fn () => 'Add Medicine For '.$get('disease').' : '.$get('type_name'))
                                                            ->schema([
                                                                Hidden::make('DiseaseTypeId')->default(fn () => $get('type_id')),
                                                                Hidden::make('IsSpecial')->default(true),
                                                                Radio::make('medicine_mode')
                                                                    ->label('Medicine')
                                                                    ->options([
                                                                        'existing' => 'Select Existing',
                                                                        'new' => 'Create New',
                                                                    ])
                                                                    ->default('existing')
                                                                    ->live()
                                                                    ->inline()
                                                                    ->columnSpanFull(),
                                                                Select::make('MedicineId')
                                                                    ->label('Existing Medicine')
                                                                    ->searchable()
                                                                    ->options(fn () => Medicine::query()->pluck('Name', 'Id')->filter())
                                                                    ->visible(fn (Get $get) => $get('medicine_mode') !== 'new')
                                                                    ->required(fn (Get $get) => $get('medicine_mode') !== 'new'),
                                                                TextInput::make('new_medicine_name')
                                                                    ->label('Medicine Name')
                                                                    ->visible(fn (Get $get) => $get('medicine_mode') === 'new')
                                                                    ->required(fn (Get $get) => $get('medicine_mode') === 'new'),
                                                                Select::make('new_medicine_form_id')
                                                                    ->label('Medicine Form')
                                                                    ->options(fn () => MedicineForm::query()->pluck('Name', 'Id')->filter())
                                                                    ->searchable()
                                                                    ->visible(fn (Get $get) => $get('medicine_mode') === 'new')
                                                                    ->required(fn (Get $get) => $get('medicine_mode') === 'new'),
                                                                TextInput::make('new_medicine_company')
                                                                    ->label('Company Name')
                                                                    ->visible(fn (Get $get) => $get('medicine_mode') === 'new'),
                                                                TextInput::make('Dose')->required(),

                                                                Select::make('TimeOfAdministrationId')
                                                                    ->label('Time of Administration')
                                                                    ->searchable()
                                                                    ->options($globalTimeOfAdministrations),

                                                                Select::make('AnupanaId')
                                                                    ->label('Anupana')
                                                                    ->searchable()
                                                                    ->options($globalAnupanas),

                                                                TextInput::make('Duration')
                                                                    ->label('Quantity')
                                                                    ->required(),
                                                            ])->action(function ($data, Set $set, Get $get) use ($globalTimeOfAdministrations, $globalAnupanas) {
                                                                $medicineId = $data['MedicineId'] ?? null;
                                                                $medicineName = null;
                                                                $medicineFormName = null;

                                                                if (($data['medicine_mode'] ?? 'existing') === 'new') {
                                                                    $medicine = Medicine::create([
                                                                        'Name' => $data['new_medicine_name'],
                                                                        'MedicineFormId' => $data['new_medicine_form_id'],
                                                                        'CompanyName' => $data['new_medicine_company'] ?? null,
                                                                        'IsSpecial' => true,
                                                                        'IsPattern' => false,
                                                                        'ClinicId' => Filament::getTenant()?->Id,
                                                                    ]);
                                                                    $medicineId = $medicine->Id;
                                                                    $medicineName = $medicine->Name;
                                                                    $medicineFormName = $medicine->medicineForm?->Name;
                                                                } else {
                                                                    $medicine = Medicine::with('medicineForm')->find($medicineId);
                                                                    $medicineName = $medicine?->Name;
                                                                    $medicineFormName = $medicine?->medicineForm?->Name;
                                                                }

                                                                DiseaseTypeMedicine::create([
                                                                    'DiseaseTypeId' => $data['DiseaseTypeId'],
                                                                    'MedicineId' => $medicineId,
                                                                    'IsSpecial' => $data['IsSpecial'],
                                                                    'Dose' => $data['Dose'],
                                                                    'TimeOfAdministrationId' => $data['TimeOfAdministrationId'],
                                                                    'AnupanaId' => $data['AnupanaId'],
                                                                    'Duration' => $data['Duration'],
                                                                    'OrderNumber' => (DiseaseTypeMedicine::query()
                                                                        ->where('DiseaseTypeId', $data['DiseaseTypeId'])
                                                                        ->where('OrderNumber', '>=', 1)
                                                                        ->max('OrderNumber') ?? 0) + 1,
                                                                ]);

                                                                $current = $get('Medicines') ?? [];
                                                                $current[] = [
                                                                    'MedicineId' => $medicineId,
                                                                    'MedicineName' => $medicineName,
                                                                    'MedicineFormName' => $medicineFormName,
                                                                    'Dose' => $data['Dose'],
                                                                    'TimeOfAdministration' => $data['TimeOfAdministrationId'] ? ($globalTimeOfAdministrations[$data['TimeOfAdministrationId']] ?? '') : '',
                                                                    'Anupana' => $data['AnupanaId'] ? ($globalAnupanas[$data['AnupanaId']] ?? '') : '',
                                                                    'Duration' => $data['Duration'],
                                                                    'Selected' => false,
                                                                ];
                                                                $set('Medicines', $current);
                                                            }),
                                                    ])->alignEnd(),

                                                    Repeater::make('Medicines')
                                                        ->deletable(false)
                                                        ->addable(false)
                                                        ->cloneable(false)
                                                        ->reorderable(false)
                                                        ->table([
                                                            Repeater\TableColumn::make('Select')->alignStart(),
                                                            Repeater\TableColumn::make('MedicineName')->alignStart(),
                                                            Repeater\TableColumn::make('MedicineFormName')->alignStart(),
                                                            Repeater\TableColumn::make('Dose')->alignStart(),
                                                            Repeater\TableColumn::make('TimeOfAdministration')->alignStart(),
                                                            Repeater\TableColumn::make('Anupana')->alignStart(),
                                                            Repeater\TableColumn::make('Quantity')->alignStart(),
                                                        ])
                                                        ->schema(function () use ($globalAnupanas, $globalTimeOfAdministrations, $globalMedicineForms) {
                                                            return [
                                                                Checkbox::make('Selected'),
                                                                Hidden::make('MedicineId'),
                                                                Hidden::make('MedicineName'),
                                                                Actions::make([
                                                                    Action::make('view_medicine')
                                                                        ->label(fn (Get $get) => $get('MedicineName') ?? '-')
                                                                        ->link()
                                                                        ->color('primary')
                                                                        ->modalHeading(fn (Get $get) => $get('MedicineName') ?? 'Medicine Details')
                                                                        ->modalSubmitAction(false)
                                                                        ->modalCancelActionLabel('Close')
                                                                        ->extraModalFooterActions([
                                                                            Action::make('print_medicine')
                                                                                ->label('Print')
                                                                                ->icon('heroicon-o-printer')
                                                                                ->color('gray')
                                                                                ->alpineClickHandler(<<<'JS'
                                                                                    let m=$el.closest('.fi-modal'),c=m.querySelector('.fi-modal-content'),t=m.querySelector('.fi-modal-heading')?.textContent||'Medicine Details',w=window.open('','_blank');w.document.write('<html><head><title>'+t+'</title><style>body{font-family:sans-serif;padding:20px} .detail{margin-bottom:12px} .label{font-weight:600;color:#374151;margin-bottom:2px} .value{color:#1f2937} .print-actions{text-align:center;margin:32px 0 24px} .print-actions button{padding:10px 32px;font-size:16px;font-weight:600;color:#fff;background:#2563eb;border:none;border-radius:6px;cursor:pointer} @media print{.print-actions{display:none}}</style></head><body>'+c.innerHTML+'<div class=print-actions><button type=button onclick=window.print()>Print</button></div></body></html>');w.document.close();w.focus()
                                                                                    JS),
                                                                        ])
                                                                        ->schema(function (Get $get) {
                                                                            $medicine = Medicine::with('medicineForm')->find($get('MedicineId'));

                                                                            if (! $medicine) {
                                                                                return [Placeholder::make('not_found')->content('Medicine not found.')->hiddenLabel()];
                                                                            }

                                                                            $fields = [
                                                                                Placeholder::make('med_name')
                                                                                    ->label('Name')
                                                                                    ->content($medicine->Name ?? '-'),
                                                                                Placeholder::make('med_company')
                                                                                    ->label('Company Name')
                                                                                    ->content($medicine->CompanyName ?? '-'),
                                                                                Placeholder::make('med_form')
                                                                                    ->label('Medicine Form')
                                                                                    ->content($medicine->medicineForm?->Name ?? '-'),
                                                                            ];

                                                                            if ($medicine->Description) {
                                                                                $fields[] = Placeholder::make('med_description')
                                                                                    ->label('Description')
                                                                                    ->content(new HtmlString($medicine->Description))
                                                                                    ->columnSpanFull();
                                                                            }

                                                                            return $fields;
                                                                        })
                                                                        ->modalWidth('lg'),
                                                                ]),

                                                                TextInput::make('MedicineFormName')
                                                                    ->label('Medicine Form')
                                                                    ->datalist($globalMedicineForms),

                                                                TextInput::make('Dose'),

                                                                TextInput::make('TimeOfAdministration')
                                                                    ->datalist($globalTimeOfAdministrations),

                                                                TextInput::make('Anupana')
                                                                    ->datalist($globalAnupanas),

                                                                TextInput::make('Duration')
                                                                    ->label('Quantity'),
                                                            ];
                                                        })
                                                        ->default(function () use ($get) {
                                                            return DiseaseTypeMedicine::query()
                                                                ->where('DiseaseTypeId', $get('type_id'))
                                                                ->where(fn ($q) => $q->whereNull('OrderNumber')->orWhere('OrderNumber', '>=', 1))
                                                                ->whereHas('medicine')
                                                                ->with([
                                                                    'medicine' => fn ($q) => $q->select(['Id', 'Name', 'MedicineFormId']),
                                                                    'medicine.medicineForm' => fn ($q) => $q->select(['Id', 'Name']),
                                                                    'timeOfAdministration' => fn ($q) => $q->select(['Id', 'NameGujarati']),
                                                                    'anupana' => fn ($q) => $q->select(['Id', 'NameGujarati']),

                                                                ])
                                                                ->select(['Id', 'MedicineId', 'Dose', 'Duration', 'TimeOfAdministrationId', 'AnupanaId', 'OrderNumber', 'DeletedDate'])
                                                                ->orderByRaw('CASE WHEN OrderNumber IS NULL THEN 1 ELSE 0 END, OrderNumber ASC')
                                                                ->get()
                                                                ->map(fn ($item) => [
                                                                    'MedicineId' => $item->medicine?->Id,
                                                                    'MedicineName' => $item->medicine?->Name,
                                                                    'MedicineFormName' => $item->medicine?->medicineForm?->Name,
                                                                    'Dose' => $item->Dose,
                                                                    'TimeOfAdministration' => $item->timeOfAdministration?->NameGujarati,
                                                                    'Anupana' => $item->anupana?->NameGujarati,
                                                                    'Duration' => $item->Duration,
                                                                ])
                                                                ->toArray();
                                                        }),
                                                ])->modalWidth(Width::SevenExtraLarge)
                                                ->stickyModalFooter()
                                                ->action(function ($data) use ($get, $set) {
                                                    $fields = collect($data['Medicines'])->where('Selected', true)->toArray();
                                                    $value = array_map(fn ($field) => [
                                                        Str::uuid()->toString() => [
                                                            'MedicineId' => $field['MedicineId'] ?? '',
                                                            'MedicineFormName' => $field['MedicineFormName'] ?? '',
                                                            'Anupana' => $field['Anupana'] ?? '',
                                                            'Dose' => $field['Dose'] ?? '',
                                                            'TimeOfAdministration' => $field['TimeOfAdministration'] ?? '',
                                                            'Duration' => $field['Duration'] ?? '',
                                                            'Amount' => 0,
                                                        ],
                                                    ], $fields);

                                                    $set('Prescriptions', array_filter(array_merge($get('Prescriptions'),
                                                        ...$value))
                                                    );
                                                }),
                                        ])->columnSpan(1),
                                        Actions::make([
                                            Action::make('disease_type_detail')
                                                ->label(fn (Get $get) => $get('type_name')) // Dynamically fetch the text
                                                ->link()
                                                ->modal()
                                                ->modalSubmitAction(false)
                                                ->modalCancelAction(false)
                                                ->schema([
                                                    Placeholder::make('description')
                                                        ->hiddenLabel(),
                                                ]),
                                        ])->columnSpan(1),

                                        ViewField::make('symptoms_ui')->hiddenLabel() // Name doesn't matter, it doesn't save data
                                            ->view('checkboxes')
                                            ->columnSpan(6),

                                        Hidden::make('type_id'),

                                    ]),

                                Radio::make('other_medicine_mode')
                                    ->label('Add Other Medicine')
                                    ->options([
                                        'existing' => 'Select Existing',
                                        'new' => 'Create New',
                                    ])
                                    ->default('existing')
                                    ->live()
                                    ->inline()
                                    ->dehydrated(false)
                                    ->columnSpanFull(),

                                Select::make('other_medicine_id')
                                    ->label('Medicine')
                                    ->dehydrated(false)
                                    ->searchable()
                                    ->preload()
                                    ->options(Medicine::query()->pluck('Name', 'Id')->filter())
                                    ->live()
                                    ->visible(fn (Get $get) => $get('other_medicine_mode') !== 'new')
                                    ->afterStateUpdated(function ($state, Get $get, Set $set) use ($globalTimeOfAdministrations, $globalAnupanas) {
                                        if (! $state) {
                                            return;
                                        }

                                        $prescriptions = $get('Prescriptions') ?? [];

                                        $alreadyAdded = collect($prescriptions)
                                            ->contains(fn ($item) => ($item['MedicineId'] ?? null) == $state);

                                        if ($alreadyAdded) {
                                            $set('other_medicine_id', null);

                                            return;
                                        }

                                        $default = DiseaseTypeMedicine::query()
                                            ->where('MedicineId', $state)
                                            ->orderByDesc('Id')
                                            ->first();

                                        $medicine = Medicine::with('medicineForm')->find($state);

                                        $prescriptions[Str::uuid()->toString()] = [
                                            'MedicineId' => $medicine?->Id ?? $state,
                                            'MedicineFormName' => $medicine?->medicineForm?->Name ?? '',
                                            'Anupana' => $default?->AnupanaId ? ($globalAnupanas[$default->AnupanaId] ?? '') : '',
                                            'Dose' => $default?->Dose ?? '',
                                            'TimeOfAdministration' => $default?->TimeOfAdministrationId ? ($globalTimeOfAdministrations[$default->TimeOfAdministrationId] ?? '') : '',
                                            'Duration' => $default?->Duration ?? '',
                                            'Amount' => 0,
                                        ];

                                        $set('Prescriptions', $prescriptions);
                                        $set('other_medicine_id', null);
                                    })
                                    ->columnSpanFull(),

                                TextInput::make('other_new_medicine_name')
                                    ->label('Medicine Name')
                                    ->dehydrated(false)
                                    ->live()
                                    ->visible(fn (Get $get) => $get('other_medicine_mode') === 'new')
                                    ->columnSpanFull(),

                                Select::make('other_new_medicine_form_id')
                                    ->label('Medicine Form')
                                    ->options(fn () => MedicineForm::query()->pluck('Name', 'Id')->filter())
                                    ->searchable()
                                    ->preload()
                                    ->dehydrated(false)
                                    ->visible(fn (Get $get) => $get('other_medicine_mode') === 'new'),

                                TextInput::make('other_new_medicine_company')
                                    ->label('Company Name')
                                    ->dehydrated(false)
                                    ->visible(fn (Get $get) => $get('other_medicine_mode') === 'new'),

                                \Filament\Schemas\Components\Actions::make([
                                    \Filament\Actions\Action::make('add_new_other_medicine')
                                        ->label('Add Medicine')
                                        ->icon('heroicon-o-plus')
                                        ->color('success')
                                        ->button()
                                        ->visible(fn (Get $get) => $get('other_medicine_mode') === 'new')
                                        ->action(function (Get $get, Set $set) {
                                            $name = trim((string) $get('other_new_medicine_name'));
                                            $medicineFormId = $get('other_new_medicine_form_id');

                                            if ($name === '' || blank($medicineFormId)) {
                                                Notification::make()
                                                    ->warning()
                                                    ->title('Enter the medicine name and select a medicine form.')
                                                    ->send();

                                                return;
                                            }

                                            $medicine = Medicine::create([
                                                'Name' => $name,
                                                'MedicineFormId' => $medicineFormId,
                                                'CompanyName' => $get('other_new_medicine_company') ?? null,
                                                'IsSpecial' => true,
                                                'IsPattern' => false,
                                                'ClinicId' => Filament::getTenant()?->Id,
                                            ]);

                                            $prescriptions = $get('Prescriptions') ?? [];
                                            $prescriptions[Str::uuid()->toString()] = [
                                                'MedicineId' => $medicine->Id,
                                                'MedicineFormName' => $medicine->medicineForm?->Name ?? '',
                                                'Anupana' => '',
                                                'Dose' => '',
                                                'TimeOfAdministration' => '',
                                                'Duration' => '',
                                                'Amount' => 0,
                                            ];

                                            $set('Prescriptions', $prescriptions);
                                            $set('other_new_medicine_name', null);
                                            $set('other_new_medicine_form_id', null);
                                            $set('other_new_medicine_company', null);
                                            $set('other_medicine_mode', 'existing');
                                        }),
                                ])->columnSpanFull(),

                                Repeater::make('Prescriptions')
                                    ->relationship('prescriptions')
                                    ->addable(false)
                                    ->table([

                                        Repeater\TableColumn::make('MedicineName'),
                                        Repeater\TableColumn::make('MedicineFormName'),
                                        Repeater\TableColumn::make('Dose'),
                                        Repeater\TableColumn::make('TimeOfAdministration'),
                                        Repeater\TableColumn::make('Anupana'),
                                        Repeater\TableColumn::make('Quantity'),
                                        Repeater\TableColumn::make('Amount'),
                                    ])
                                    ->schema([
                                        Hidden::make('MedicineId'),
                                        Placeholder::make('MedicineName')->content(fn (Get $get) => Medicine::where('Id', $get('MedicineId'))?->select('Name')->first()?->Name ?? ''),

                                        TextInput::make('MedicineFormName')
                                            ->datalist($globalMedicineForms),

                                        TextInput::make('Dose'),

                                        TextInput::make('TimeOfAdministration')
                                            ->datalist($globalTimeOfAdministrations),

                                        TextInput::make('Anupana')
                                            ->datalist($globalAnupanas),
                                        TextInput::make('Duration')
                                            ->label('Quantity'),

                                        TextInput::make('Amount')
                                            ->extraAttributes(['class' => 'medicine-amount'])
                                            ->afterStateUpdatedJs(<<<'JS'
        let prescriptions = $get('../')
        let total = Object.values(prescriptions).reduce((acc, curr) => {
        return acc + (+curr.Amount || 0);
        }, 0);
        $set('../../MedicinesFee', total)
        JS
                                            )
                                            ->numeric(),
                                    ])
                                    ->default([])
                                    ->compact()
                                    ->columnSpanFull()
                                    ->cloneable(),

                                TextInput::make('ConsultationFee')
                                    ->numeric(),
                                TextInput::make('MedicinesFee')
                                    ->id('medicine-fee')
                                    ->numeric(),

                                DateTimePicker::make('NextAppointmentDate')
                                    ->displayFormat('d/m/Y h:i A')
                                    ->format('Y-m-d H:i:s')
                                    ->seconds(false)
                                    ->timezone(config('app.timezone'))
                                    ->native(false)
                                    ->extraAttributes(['class' => 'next-appointment-date-picker'])
                                    ->disabledDates(fn (): array => AppointmentAvailability::unavailableDatesForClinic(Filament::getTenant()?->Id))
                                    ->helperText('Days marked as not available in the calendar cannot be selected.')
                                    ->rule(function () {
                                        return function (string $attribute, mixed $value, Closure $fail): void {
                                            if (blank($value)) {
                                                return;
                                            }

                                            if (AppointmentAvailability::dateIsUnavailableForClinic(Filament::getTenant()?->Id, $value)) {
                                                $fail('This day is marked as not available in the calendar. Please choose another appointment date.');
                                            }
                                        };
                                    }),
                                self::patientRemarkField(),
                                Textarea::make('Note')
                                    ->columnSpanFull(),
                            ];
                        })->columns(3),
                    'vital' => Tabs\Tab::make('Vital')
                        ->badge(fn (?PatientHistory $record) => self::hasFilledFields($record?->vital) ? '●' : null)
                        ->badgeColor('danger')
                        ->schema([
                            Fieldset::make('Vitals')
                                ->relationship('vital')
                                ->schema([
                                    TextInput::make('BodyTemperature')->default(''),
                                    TextInput::make('PluseRate')->label('PulseRate')->default(''),
                                    TextInput::make('RespirationRate')->default(''),
                                    TextInput::make('BloodPressure')->default(''),
                                    TextInput::make('Spo2')->default(''),
                                    TextInput::make('DiabetesCount')->default(''),
                                ]),
                        ]),
                    'gynec' => Tabs\Tab::make('Gynec History')
                        ->badge(fn (?PatientHistory $record) => self::hasFilledFields($record?->womenHistory) ? '●' : null)
                        ->badgeColor('danger')
                        ->schema([
                            Fieldset::make('Gynec History')
                                ->relationship('womenHistory')
                                ->schema([
                                    Section::make('General Assessment')
                                        ->schema([
                                            Textarea::make('Chief_complaint')
                                                ->columnSpanFull()
                                                ->rows(2),

                                            Grid::make(3)
                                                ->schema([
                                                    TextInput::make('Bp')
                                                        ->label('Blood Pressure')
                                                        ->placeholder('120/80')
                                                        ->suffix('mmHg'),
                                                    TextInput::make('Pulse')
                                                        ->numeric()
                                                        ->suffix('bpm'),
                                                    TextInput::make('Weight')
                                                        ->numeric()
                                                        ->suffix('kg'),
                                                ]),
                                        ]),

                                    // 2. Menstrual History
                                    Section::make('Menstrual History')
                                        ->columns(3)
                                        ->schema([
                                            DatePicker::make('First_menstrual_period')
                                                ->label('Menarche Date')
                                                ->maxDate(now())
                                                ->displayFormat('d/m/Y')
                                                ->native(false),
                                            DatePicker::make('Last_menstrual_period')
                                                ->label('LMP')
                                                ->maxDate(now())
                                                ->displayFormat('d/m/Y')
                                                ->native(false),
                                            TextInput::make('Duration')
                                                ->numeric()
                                                ->suffix('Days'),

                                            Select::make('Regular_irregular')
                                                ->label('Cycle Regularity')
                                                ->options([
                                                    'Regular' => 'Regular',
                                                    'Irregular' => 'Irregular',
                                                ]),

                                            Select::make('Painful_painless')
                                                ->label('Dysmenorrhea')
                                                ->options([
                                                    'Painless' => 'Painless',
                                                    'Painful' => 'Painful',
                                                ]),

                                            Select::make('Scanty_moderate_excessive')
                                                ->label('Flow Volume')
                                                ->options([
                                                    'Scanty' => 'Scanty',
                                                    'Moderate' => 'Moderate',
                                                    'Excessive' => 'Excessive',
                                                ]),

                                            TextInput::make('Pads_used_per_day')
                                                ->label('Pads per Day')
                                                ->numeric(),
                                        ]),

                                    // 3. Obstetric History (GPLAD)
                                    Section::make('Obstetric History')
                                        ->description('Gravida, Parity, Live, Abortion, Dead')
                                        ->columns(5)
                                        ->schema([
                                            TextInput::make('Gravida')->numeric(),
                                            TextInput::make('Parity')->numeric(),
                                            TextInput::make('Abortion')->numeric(),
                                            TextInput::make('Live')->numeric(),
                                            TextInput::make('Dead')->numeric(),

                                            DatePicker::make('Last_delivery')
                                                ->label('Date of Last Delivery')
                                                ->maxDate(now())
                                                ->displayFormat('d/m/Y')
                                                ->native(false)
                                                ->columnSpan(2), // Spans 2 columns for better look

                                            DatePicker::make('Expected_delivery_date')
                                                ->label('EDD')
                                                ->minDate(now())
                                                ->displayFormat('d/m/Y')
                                                ->native(false)
                                                ->columnSpan(3),
                                        ]),

                                    // 4. Delivery History Details
                                    Section::make('Delivery Mode & History')
                                        ->collapsible()
                                        ->collapsed() // Keep it closed by default to save space
                                        ->schema([
                                            Grid::make(3)
                                                ->schema([
                                                    Select::make('Full_term_yes_no')
                                                        ->label('Full Term?')
                                                        ->options(['Yes' => 'Yes', 'No' => 'No']),
                                                    Select::make('Pre_term_yes_no')
                                                        ->label('Pre Term?')
                                                        ->options(['Yes' => 'Yes', 'No' => 'No']),
                                                    Select::make('Lower_segment_yes_no')
                                                        ->label('LSCS?')
                                                        ->options(['Yes' => 'Yes', 'No' => 'No']),
                                                    Select::make('Forcep_yes_no')
                                                        ->label('Forceps Used?')
                                                        ->options(['Yes' => 'Yes', 'No' => 'No']),
                                                    Select::make('Vacum_yes_no')
                                                        ->label('Vacuum Used?')
                                                        ->options(['Yes' => 'Yes', 'No' => 'No']),
                                                ]),
                                        ]),

                                    // 5. Personal History
                                    Section::make('Personal History')
                                        ->columns(2)
                                        ->schema([
                                            Select::make('Appetizer_regular_irregular')
                                                ->label('Appetite')
                                                ->options(['Regular' => 'Regular', 'Irregular' => 'Irregular']),
                                            Select::make('Sleep_regular_irregular')
                                                ->label('Sleep')
                                                ->options(['Regular' => 'Regular', 'Irregular' => 'Irregular']),
                                            Select::make('Stool_regular_irregular')
                                                ->label('Bowel Habit')
                                                ->options(['Regular' => 'Regular', 'Irregular' => 'Irregular']),
                                            Select::make('Urine_normal_abnormal')
                                                ->label('Micturition')
                                                ->options(['Normal' => 'Normal', 'Abnormal' => 'Abnormal']),

                                            Textarea::make('Coital_history')->rows(2),
                                            Textarea::make('Contraceptive_history')->rows(2),
                                        ]),

                                    // 6. Examination
                                    Section::make('Examination')
                                        ->schema([
                                            Textarea::make('Local_examination')
                                                ->label('Local Exam')
                                                ->rows(3),

                                            Grid::make(2)
                                                ->schema([
                                                    Textarea::make('P_s')
                                                        ->label('Per Speculum (P/S)'),
                                                    Textarea::make('P_v')
                                                        ->label('Per Vaginum (P/V)'),
                                                ]),
                                        ]),

                                    // 7. Investigations & Other
                                    Section::make('Conclusion')
                                        ->schema([
                                            Textarea::make('Investigations')
                                                ->rows(3),
                                            Textarea::make('Other')
                                                ->label('Other Notes')
                                                ->rows(2),
                                        ]),
                                ]),
                        ]),
                    'panchakarma' => Tabs\Tab::make('Panchakarma')
                        ->badge(fn (?PatientHistory $record) => $record?->patientHistoryPanchakarmas()->whereNotNull('Detail')->where('Detail', '!=', '')->exists() ? '●' : null)
                        ->badgeColor('danger')
                        ->schema(
                            [
                                Repeater::make('panchakarmas')
                                    ->relationship('patientHistoryPanchakarmas')
                                    ->label('Panchakarma')
                                    ->addable(false)
                                    ->deletable(false)
                                    ->table([
                                        Repeater\TableColumn::make('Panchakarma'),
                                        Repeater\TableColumn::make('Detail'),
                                    ])
                                    ->reorderable(false) // Important to keep the list fixed
                                    ->schema([
                                        // 2. The "Label" Field (The Panchakarma Type)
                                        Select::make('PanchakarmaId')
                                            ->label('Panchakarma')
                                            ->options(Panchakarma::pluck('Name', 'Id'))
                                            ->disabled()
                                            ->dehydrated(),

                                        // 3. The Editable Field
                                        TextInput::make('Detail'),
                                    ])
                                    ->afterStateHydrated(function (Repeater $component, ?array $state) {
                                        $masters = Panchakarma::all();

                                        $existing = collect($state ?? []);

                                        $items = [];

                                        foreach ($masters as $master) {
                                            $found = $existing->firstWhere('PanchakarmaId', $master->Id);

                                            if ($found) {
                                                $items[] = $found;
                                            } else {
                                                $items[] = [
                                                    'PanchakarmaId' => $master->Id,
                                                    'Detail' => null,
                                                ];
                                            }
                                        }

                                        // Force the repeater to use our merged list
                                        $component->state($items);
                                    }),
                            ]
                        ),
                    'roga_pariksa' => self::rogaPariska(),

                    'hetu_pariksa' => Tabs\Tab::make('HetuPariksa')
                        ->badge(fn (?PatientHistory $record) => self::hasFilledFields($record?->hetuPariksa) ? '●' : null)
                        ->badgeColor('danger')
                        ->schema([
                            HetuPariksaForm::configure($schema),
                        ]),

                    'astavidhya_pariksha' => Tabs\Tab::make('AstavidhyaPariksha')
                        ->label('Astavidhya Pariksha')
                        ->badge(fn (?PatientHistory $record) => self::hasFilledFields($record?->astavidhyaPariksha) ? '●' : null)
                        ->badgeColor('danger')
                        ->schema([
                            AstavidhyaParikshaForm::configure(),
                        ]),

                    'fungal_infection' => Tabs\Tab::make('FungalInfection')
                        ->label('Fungal Infection')
                        ->badge(fn (?PatientHistory $record) => self::hasFilledFields($record?->fungalInfection) ? '●' : null)
                        ->badgeColor('danger')
                        ->schema([
                            FungalInfectionForm::configure(),
                        ]),

                    'patient_reports' => Tabs\Tab::make('Patient Reports')
                        ->badge(fn (?PatientHistory $record) => $record?->patientRecords()->exists() ? '●' : null)
                        ->badgeColor('danger')
                        ->schema([
                            Repeater::make('patientRecords')
                                ->relationship('patientRecords')
                                ->label('Patient Reports')
                                ->schema([
                                    TakePicture::make('capture')
                                        ->label('Capture')
                                        ->disk('public')
                                        ->visibility('public')
                                        ->showCameraSelector()
                                        ->aspect('16:9')
                                        ->imageQuality(80)
                                        ->shouldDeleteOnEdit(false)
                                        ->formatStateUsing(fn (?string $state, ?Model $record): ?string => static::getCapturePreviewState($state, $record, 'patient.records.view'))
                                        ->mutateDehydratedStateUsing(fn (?string $state, ?Model $record): ?string => static::restoreCaptureState($state, $record, 'patient.records.view')),
                                ])
                                ->columns(1)
                                ->columnSpanFull()
                                ->cloneable()
                                ->defaultItems(0),
                        ]),

                    'sketches' => Tabs\Tab::make('Sketches')
                        ->badge(fn (?PatientHistory $record) => $record?->sketches()->exists() ? '●' : null)
                        ->badgeColor('danger')
                        ->schema([
                            Repeater::make('sketches')
                                ->relationship('sketches')
                                ->label('ScratchPad')
                                ->schema([
                                    SignaturePad::make('sketch')
                                        ->penColor('#000000')
                                        ->penColorOnDark('#000000')
                                        ->exportPenColor('#000000')
                                        ->required()
                                        ->columnSpanFull(),
                                ])
                                ->columns(1)
                                ->columnSpanFull()
                                ->cloneable()
                                ->defaultItems(0),
                        ]),

                    'captures' => Tabs\Tab::make('Capture Photos')
                        ->badge(fn (?PatientHistory $record) => $record?->captures()->exists() ? '●' : null)
                        ->badgeColor('danger')
                        ->schema([
                            Repeater::make('captures')
                                ->relationship('captures')
                                ->label('Capture Photos')
                                ->schema([
                                    TakePicture::make('capture')
                                        ->label('Capture')
                                        ->disk('public')
                                        ->visibility('public')
                                        ->showCameraSelector()
                                        ->aspect('16:9')
                                        ->imageQuality(80)
                                        ->shouldDeleteOnEdit(false)
                                        ->formatStateUsing(fn (?string $state, ?Model $record): ?string => static::getCapturePreviewState($state, $record, 'patient.captures.view'))
                                        ->mutateDehydratedStateUsing(fn (?string $state, ?Model $record): ?string => static::restoreCaptureState($state, $record, 'patient.captures.view')),
                                ])
                                ->columns(1)
                                ->columnSpanFull()
                                ->cloneable()
                                ->defaultItems(0),
                        ]),

                    'patient_files' => Tabs\Tab::make('Patient Files')
                        ->badge(fn (?PatientHistory $record) => $record?->patientFiles()->exists() ? '●' : null)
                        ->badgeColor('danger')
                        ->schema([
                            Repeater::make('patientFiles')
                                ->relationship('patientFiles')
                                ->label('Patient Files')
                                ->schema([
                                    FileUpload::make('File')
                                        ->preserveFilenames(true)
                                        ->disk('local')
                                        ->directory('patient-files/'.Filament::getTenant()?->Id)
                                        ->visibility('private')
                                        ->required()
                                        ->columnSpanFull(),
                                ])
                                ->columns(1)
                                ->columnSpanFull()
                                ->cloneable()
                                ->defaultItems(0),
                        ]),

                ], PatientHistoryVisibility::visibleForms())))
                    ->visible(fn (): bool => PatientHistoryVisibility::visibleForms() !== [])
                    ->columnSpanFull(),
                self::reviewersField(),
            ]);
    }

    public static function patientRemarkField(): Textarea
    {
        return Textarea::make('patient_remark')
            ->label('Remark')
            ->helperText('Shared across all histories for this patient.')
            ->afterStateHydrated(function (Textarea $component, ?PatientHistory $record, $livewire): void {
                if ($component->getState() !== null) {
                    return;
                }

                $patientId = $record?->PatientId
                    ?? $livewire->getParentRecord()?->getKey()
                    ?? request()->route('patient');
                if ($patientId) {
                    $component->state(Patient::query()->whereKey($patientId)->value('Remark'));
                }
            })
            ->dehydrated(false)
            ->extraInputAttributes(['style' => 'background-color: #fee2e2; color: #7f1d1d;'])
            ->columnSpanFull();
    }

    public static function reviewersField(): Select
    {
        return Select::make('reviewers')
            ->label('Reviewed by')
            ->placeholder('Select one or more doctors')
            ->multiple()
            ->relationship('reviewers', 'name', modifyQueryUsing: function (Builder $query, ?PatientHistory $record): Builder {
                // A deleted doctor is only an option on visits they already reviewed.
                return $query->where(function (Builder $query) use ($record) {
                    $query->whereNull('clinic_doctors.deleted_at');

                    if ($record?->exists) {
                        $query->orWhere('patient_history_reviewers.patient_history_id', $record->getKey());
                    }
                })->orderBy('clinic_doctors.name');
            })
            ->getOptionLabelFromRecordUsing(fn (ClinicDoctor $record): string => $record->displayName())
            ->searchable(['name', 'specialization'])
            ->preload()
            ->columnSpanFull();
    }

    protected static function getDiseaseTypesData($diseaseIds): array
    {
        if (empty($diseaseIds)) {
            return [];
        }

        $diseaseTypes = DiseaseType::query()->with(['symptoms' => function ($q) {
            $q->select('symptoms.Id', 'symptoms.Name', 'symptoms.NameEnglish', 'symptoms.NameGujarati');
        }])->whereIn('diseaseId', $diseaseIds)
            ->get();

        return $diseaseTypes->map(function ($type) {
            return [
                'type_id' => $type->Id,
                'type_name' => $type->Name ?? 'Unknown Type',
                'description' => $type->Description ?? 'Kaboom',
                'disease' => $type->Disease->Name ?? '',
                'symptoms_options' => $type->symptoms->select('Name', 'NameEnglish', 'NameGujarati', 'Id')->toArray(),
            ];
        })->toArray();
    }

    /**
     * A Roga Pariksa checkbox list that tolerates legacy radio values: values are matched to option
     * keys case-insensitively, and any value matching no option is kept as an extra ticked option
     * so it is never dropped or rejected on save.
     *
     * @param  array<string, string>  $options
     */
    private static function rogaCheckboxList(string $name, string $label, array $options, int $columns = 1): CheckboxList
    {
        $keysByLowercase = collect(array_keys($options))
            ->mapWithKeys(fn (string $key): array => [strtolower($key) => $key]);

        return CheckboxList::make($name)
            ->label($label)
            ->options(fn (?array $state): array => $options + collect($state ?? [])
                ->reject(fn (mixed $value): bool => array_key_exists((string) $value, $options))
                ->mapWithKeys(fn (mixed $value): array => [(string) $value => (string) $value])
                ->all())
            ->formatStateUsing(fn (?array $state): array => collect($state ?? [])
                ->map(fn (mixed $value): string => $keysByLowercase[strtolower((string) $value)] ?? (string) $value)
                ->unique()
                ->values()
                ->all())
            ->columns(['default' => min($columns, 2), 'md' => $columns]);
    }

    public static function rogaPariska()
    {

        return Tabs\Tab::make('RogaPariska')
            ->badge(fn (?PatientHistory $record) => self::hasFilledFields($record?->rogaPariksa) ? '●' : null)
            ->badgeColor('danger')
            ->schema([
                Group::make()->relationship('rogaPariksa')->schema([

                    Section::make('1) Dhosha')
                        ->description('Select the applicable Dhoshas')
                        ->schema([
                            Grid::make(3)
                                ->schema([
                                    Checkbox::make('Vat')->label('Vat'),
                                    Checkbox::make('Pit')->label('Pit'),
                                    Checkbox::make('Kaf')->label('Kaf'),
                                ]),
                        ]),

                    // 2. Dooshya (Grouped by Sub-categories)
                    Section::make('2) Dooshya')
                        ->schema([
                            Fieldset::make('Dhatu')
                                ->schema([
                                    Checkbox::make('Rasa'),
                                    Checkbox::make('Rakta'),
                                    Checkbox::make('Mansa'),
                                    Checkbox::make('Meda'),
                                    Checkbox::make('Asthi'),
                                    Checkbox::make('Majja'),
                                    Checkbox::make('Shukra'),
                                ])->columns(4),

                            Fieldset::make('Upadhatu')
                                ->schema([
                                    Checkbox::make('Stanya'),
                                    Checkbox::make('Raja'),
                                    Checkbox::make('Kandara'),
                                    Checkbox::make('Sira'),
                                    Checkbox::make('Dhamani'),
                                    Checkbox::make('Twacha'),
                                    Checkbox::make('Snau'),
                                ])->columns(4),

                            Fieldset::make('Mala')
                                ->schema([
                                    Checkbox::make('Poorisha'),
                                    Checkbox::make('Mootra'),
                                    Checkbox::make('Sweda'),
                                    Checkbox::make('Kapha'), // Note: Specific Mala Kapha
                                    Checkbox::make('Pitta'), // Note: Specific Mala Pitta
                                    Checkbox::make('Khamala'),
                                    Checkbox::make('Kesha'),
                                    Checkbox::make('Nakha'),
                                    Checkbox::make('Akshisneha'),
                                    Checkbox::make('Loma'),
                                    Checkbox::make('Shmashru'),
                                ])->columns(4),
                        ]),

                    // 3. Srotasa & Rogamarga (Combined for layout efficiency)
                    Section::make('Pathology & Channels')
                        ->schema([
                            Fieldset::make('3) Srotasa & Srotodushti Type')
                                ->schema([
                                    Checkbox::make('Sanaga')->label('Sanaga'),
                                    Checkbox::make('Vimargagamana')->label('Vimargagamana'),
                                    Checkbox::make('Atipravrutti')->label('Atipravrutti'),
                                    Checkbox::make('Sira_granthi')->label('Sira Granthi'),
                                ])->columns(4),

                            Fieldset::make('7) Rogamarga')
                                ->schema([
                                    Checkbox::make('Koshtha'),
                                    Checkbox::make('Shakha'),
                                    Checkbox::make('Marma'),
                                ])->columns(3),
                        ]),

                    // 4. Examination Factors (Agni, Locations, Nature)
                    Section::make('Examination Factors')
                        ->columns(2)
                        ->schema([
                            self::rogaCheckboxList('Agni', '4) Agni', RogaPariksa::AGNI, columns: 4),
                            self::rogaCheckboxList('Udbhavasthana', '5) Udbhavasthana', RogaPariksa::AMA_PAKWA, columns: 2),
                            self::rogaCheckboxList('Adhishthana', '6) Adhishthana', RogaPariksa::AMA_PAKWA, columns: 2),
                        ]),

                    // 8. Vyadhi Swarupa (Nature of Disease)
                    Section::make('8) Vyadhi Swarupa')
                        ->columns(3)
                        ->schema([
                            self::rogaCheckboxList('Vyadhi_swarupa1', 'Onset', RogaPariksa::VYADHI_ONSET),
                            self::rogaCheckboxList('Vyadhi_swarupa2', 'Severity', RogaPariksa::VYADHI_SEVERITY),
                            self::rogaCheckboxList('Vyadhi_swarupa3', 'Chronicity', RogaPariksa::VYADHI_CHRONICITY),
                        ]),

                    // Detailed Clinical Notes
                    Section::make('Clinical Observations')
                        ->schema([
                            Grid::make(2)->schema([
                                Textarea::make('Nidaana')
                                    ->label('Nidaana (Etiology)')
                                    ->rows(3),
                                Textarea::make('Poorvarupa')
                                    ->label('Poorvarupa (Prodromal Symptoms)')
                                    ->rows(3),
                                Textarea::make('Roopa')
                                    ->label('Roopa (Signs & Symptoms)')
                                    ->rows(3),
                                Textarea::make('Sampraapti')
                                    ->label('Sampraapti (Pathogenesis)')
                                    ->rows(3),
                            ]),

                            Grid::make(2)->schema([
                                Textarea::make('Upashaya')
                                    ->label('Upashaya')
                                    ->rows(2),
                                Textarea::make('Anupashaya')
                                    ->label('Anupashaya')
                                    ->rows(2),
                            ]),
                        ]),

                    // Diagnosis & Prognosis
                    Section::make('Diagnosis & Prognosis')
                        ->schema([
                            Textarea::make('Sambhavitha_vyadhi')
                                ->label('Sambhavitha Vyadhi')
                                ->rows(2),

                            Textarea::make('Rogavinischaya')
                                ->label('Rogavinischaya (Final Diagnosis)')
                                ->rows(2),

                            Grid::make(2)
                                ->schema([
                                    self::rogaCheckboxList('Vyadhi_avastha1', 'Vyadhi Avastha (State)', RogaPariksa::VYADHI_STATE, columns: 2),
                                    self::rogaCheckboxList('Vyadhi_avastha2', 'Vyadhi Avastha (Depth)', RogaPariksa::VYADHI_DEPTH, columns: 2),
                                ]),

                            self::rogaCheckboxList('Prognosis', 'Saadhyaasaadhyataa (Prognosis)', RogaPariksa::PROGNOSIS, columns: 5)
                                ->columnSpanFull(),
                        ]),

                    // Additional Notes
                    Section::make('Complications & Etiology')
                        ->schema([
                            Textarea::make('Upadrava')
                                ->label('Upadrava (Complications)')
                                ->rows(3),
                            Textarea::make('Nidana')
                                ->label('Nidana (Detailed Etiology)')
                                ->rows(3),
                        ]),
                ])->columns(),
            ]);

    }

    /**
     * Swap a stored capture path for its authenticated streaming URL so the
     * TakePicture preview works regardless of the app's base path or storage symlink.
     */
    protected static function getCapturePreviewState(?string $state, ?Model $record, string $routeName): ?string
    {
        if (blank($state) || Str::startsWith($state, 'data:image/')) {
            return $state;
        }

        return static::getCapturePreviewUrl($record, $routeName) ?? $state;
    }

    protected static function restoreCaptureState(?string $state, ?Model $record, string $routeName): ?string
    {
        if (blank($state)) {
            return $state;
        }

        $previewUrl = static::getCapturePreviewUrl($record, $routeName);

        if ($previewUrl && $state === $previewUrl) {
            return $record->getRawOriginal('capture') ?: $record->capture;
        }

        return $state;
    }

    protected static function getCapturePreviewUrl(?Model $record, string $routeName): ?string
    {
        if (! $record?->exists || blank($record->getRawOriginal('capture'))) {
            return null;
        }

        return route($routeName, ['record' => $record]);
    }

    /**
     * Check if a related model has any meaningful (non-empty) data,
     * excluding system/meta columns like id, foreign keys, timestamps, and audit fields.
     */
    private static function hasFilledFields(?Model $model): bool
    {
        if (! $model) {
            return false;
        }

        $exclude = collect([
            'id',
            'patient_history_id', 'patienthistoryid',
            'created_at', 'updated_at',
            'createddate', 'modifieddate', 'deleteddate',
            'createdby', 'modifiedby', 'deletedby', 'isdeleted',
        ]);

        return collect($model->attributesToArray())
            ->reject(fn ($value, $key) => $exclude->contains(strtolower($key)))
            ->contains(fn ($value) => $value !== null && $value !== '' && $value !== false && $value !== 0 && $value !== []);
    }
}
