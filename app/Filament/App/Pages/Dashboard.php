<?php

namespace App\Filament\App\Pages;

use App\Filament\App\Widgets\Calendar;
use App\Filament\App\Widgets\MonthlyPatientsChart;
use App\Filament\App\Widgets\StatsOverview;
use App\Support\DashboardPeriod;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?int $navigationSort = 1;

    public function filtersForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        Select::make('month')
                            ->label('Month')
                            ->options(DashboardPeriod::monthOptions())
                            ->placeholder('Current month'),
                        DatePicker::make('startDate')
                            ->label('From')
                            ->displayFormat('d/m/Y')
                            ->native(false),
                        DatePicker::make('endDate')
                            ->label('To')
                            ->displayFormat('d/m/Y')
                            ->native(false),
                    ])
                    ->columns(3)
                    ->columnSpanFull(),
            ]);
    }

    public function getWidgets(): array
    {
        return [
            StatsOverview::class,
            MonthlyPatientsChart::class,
            Calendar::class,
        ];
    }
}
