<?php

namespace App\Filament\App\Resources\Patients\Resources\PatientHistories\Schemas;

use App\Models\FungalInfection;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;

class FungalInfectionForm
{
    public static function configure(): Group
    {
        return Group::make()
            ->relationship('fungalInfection')
            ->schema([
                Section::make('ફંગલ ઇન્ફેક્શન')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextInput::make('Since')
                                    ->label('કેટલા સમય થી'),

                                Toggle::make('FamilyMemberAffected')
                                    ->label('ઘર માં બીજું કોઈને')
                                    ->inline(false),
                            ]),

                        CheckboxList::make('AffectedAreas')
                            ->label('ક્યાં ભાગ માં છે')
                            ->options(FungalInfection::AFFECTED_AREAS)
                            ->columns(['default' => 2, 'md' => 4]),

                        Grid::make(2)
                            ->schema([
                                CheckboxList::make('PreviousTreatments')
                                    ->label('દવા લીધી છે')
                                    ->options(FungalInfection::PREVIOUS_TREATMENTS)
                                    ->columns(3),

                                TextInput::make('PreviousTreatmentDuration')
                                    ->label('કેટલો સમય'),
                            ]),

                        CheckboxList::make('OngoingMedicines')
                            ->label('બીજી કોઈ દવા ચાલુ છે')
                            ->options(FungalInfection::ONGOING_MEDICINES)
                            ->columns(['default' => 2, 'md' => 5]),

                        CheckboxList::make('MilkTimings')
                            ->label('દૂધ')
                            ->options(FungalInfection::MILK_TIMINGS)
                            ->columns(3),

                        CheckboxList::make('FoodHabits')
                            ->label('ખોરાક')
                            ->options(FungalInfection::FOOD_HABITS)
                            ->columns(['default' => 2, 'md' => 5]),

                        Textarea::make('Remark')
                            ->label('Remark')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
