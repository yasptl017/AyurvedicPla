<?php

namespace App\Filament\App\Resources\Patients\Resources\PatientHistories\Schemas;

use App\Models\AstavidhyaPariksha;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Illuminate\Support\HtmlString;

class AstavidhyaParikshaForm
{
    private static function boldLabel(string $text): HtmlString
    {
        return new HtmlString('<strong>'.e($text).'</strong>');
    }

    public static function configure(): Group
    {
        return Group::make()
            ->relationship('astavidhyaPariksha')
            ->schema([
                Section::make('અષ્ટવિધ્ય પરિક્ષા')
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                CheckboxList::make('Nadi')
                                    ->label(self::boldLabel('નાડી'))
                                    ->options(AstavidhyaPariksha::NADI)
                                    ->columnSpanFull(),

                                CheckboxList::make('Mal')
                                    ->label(self::boldLabel('મલ'))
                                    ->options(AstavidhyaPariksha::MAL),

                                CheckboxList::make('Mutra')
                                    ->label(self::boldLabel('મુત્ર'))
                                    ->options(AstavidhyaPariksha::MUTRA),

                                CheckboxList::make('Jihva')
                                    ->label(self::boldLabel('જીહવા'))
                                    ->options(AstavidhyaPariksha::JIHVA),

                                CheckboxList::make('Sparsha')
                                    ->label(self::boldLabel('સ્પર્શ'))
                                    ->options(AstavidhyaPariksha::SPARSHA),

                                CheckboxList::make('Kshudha')
                                    ->label(self::boldLabel('ક્ષુધા'))
                                    ->options(AstavidhyaPariksha::KSHUDHA),

                                CheckboxList::make('Nindra')
                                    ->label(self::boldLabel('નિંદ્રા'))
                                    ->options(AstavidhyaPariksha::NINDRA),
                            ]),

                        Fieldset::make('આર્તવ')
                            ->schema([
                                Grid::make(2)
                                    ->schema([
                                        CheckboxList::make('AartavRegular')
                                            ->label(self::boldLabel('Regular'))
                                            ->options(AstavidhyaPariksha::AARTAV),

                                        CheckboxList::make('AartavIrregular')
                                            ->label(self::boldLabel('Irregular'))
                                            ->options(AstavidhyaPariksha::AARTAV),
                                    ]),
                            ]),

                        Textarea::make('Remark')
                            ->label('Remark')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
