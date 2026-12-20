<?php

namespace App\Filament\App\Resources\Patients\RelationManagers;

use App\Filament\App\Resources\Patients\Resources\PatientHistories\PatientHistoryResource;
use App\Filament\App\Resources\Patients\Resources\PatientHistories\Schemas\PatientHistoryForm;
use App\Models\PatientHistory;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentView;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class HistoryRelationManager extends RelationManager
{
    protected static string $relationship = 'patientHistories';

    protected static ?string $relatedResource = PatientHistoryResource::class;

    public ?string $diseaseSearch = null;

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                View::make('filament.app.relation-managers.patient-histories-list')
                    ->viewData(fn () => [
                        'histories' => $this->getHistoryRecords(),
                        'ownerRecord' => $this->getOwnerRecord(),
                        'diseaseSearch' => $this->diseaseSearch,
                    ]),
            ]);
    }

    /**
     * @return Collection<int, PatientHistory>
     */
    protected function getHistoryRecords(): Collection
    {
        $search = trim((string) $this->diseaseSearch);

        return $this->getOwnerRecord()
            ->patientHistories()
            ->with([
                'patient:Id,complain_of,history_of,Remark',
                'reviewers',
                'diseases:Id,Name',
                'symptoms:Id,Name',
                'modernSymptoms:Id,Name',
                'prescriptions.medicine:Id,Name',
                'vital',
                'womenHistory',
                'panchakarmas:Id,Name',
                'rogaPariksa',
                'hetuPariksa',
                'fungalInfection',
                'patientRecords',
                'sketches',
                'captures',
                'patientFiles',
            ])
            ->when($search !== '', fn (Builder $query) => $query->whereHas(
                'diseases',
                fn (Builder $diseaseQuery) => $diseaseQuery->where('diseases.Name', 'like', "%{$search}%")
            ))
            ->latest('CreatedDate')
            ->get();
    }

    public function editReviewersAction(): EditAction
    {
        return EditAction::make('editReviewers')
            ->record(fn (array $arguments): PatientHistory => $this->getOwnerRecord()
                ->patientHistories()
                ->findOrFail($arguments['historyId']))
            ->modal()
            ->modalHeading('Reviewing doctors')
            ->schema([PatientHistoryForm::reviewersField()])
            ->successNotificationTitle('Reviewers saved');
    }

    public function repeatHistory(int|string $historyId): void
    {
        /** @var PatientHistory $record */
        $record = $this->getOwnerRecord()
            ->patientHistories()
            ->with([
                'prescriptions',
                'diseases',
                'symptoms',
                'modernSymptoms',
                'panchakarmas',
                'womenHistory',
                'vital',
                'rogaPariksa',
                'hetuPariksa',
                'patientFiles',
                'sketches',
                'captures',
            ])
            ->findOrFail($historyId);

        $newHistory = DB::transaction(function () use ($record): PatientHistory {
            $newHistory = $record->replicate(['prescriptions_count']);
            $newHistory->CreatedDate = now();
            $newHistory->save();

            foreach ($record->prescriptions as $prescription) {
                $newHistory->prescriptions()->save($prescription->replicate());
            }

            $diseases = $record->diseases()->withPivot(['DiseaseTypeId'])->get()
                ->mapWithKeys(fn ($item) => [
                    $item->Id => ['DiseaseTypeId' => $item->pivot->DiseaseTypeId],
                ]);
            $newHistory->diseases()->attach($diseases);

            $newHistory->symptoms()->attach($record->symptoms()->pluck('SymptomId'));
            $newHistory->modernSymptoms()->attach($record->modernSymptoms()->pluck('modernsymptoms.Id'));

            $panchakarmas = $record->panchakarmas()->withPivot(['Detail'])->get()
                ->mapWithKeys(fn ($item) => [
                    $item->Id => ['Detail' => $item->pivot->Detail],
                ]);
            $newHistory->panchakarmas()->attach($panchakarmas);

            $relations = ['womenHistory', 'vital', 'rogaPariksa', 'hetuPariksa'];

            foreach ($relations as $relation) {
                if ($record->$relation) {
                    $newHistory->$relation()->save($record->$relation->replicate());
                }
            }

            foreach ($record->patientFiles as $file) {
                $newHistory->patientFiles()->create($file->only(['File']));
            }

            foreach ($record->sketches as $sketch) {
                $newHistory->sketches()->create($sketch->only(['sketch']));
            }

            foreach ($record->captures as $capture) {
                $newHistory->captures()->create($capture->only(['capture']));
            }

            return $newHistory;
        });

        $url = PatientHistoryResource::getUrl('edit', [
            'record' => $newHistory->Id,
            'patient' => $this->getOwnerRecord()->Id,
        ]);

        $this->redirect($url, navigate: FilamentView::hasSpaMode($url));
    }
}
