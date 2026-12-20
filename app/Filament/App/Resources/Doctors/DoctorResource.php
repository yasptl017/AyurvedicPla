<?php

namespace App\Filament\App\Resources\Doctors;

use App\Filament\App\Resources\Doctors\Pages\ManageDoctors;
use App\Models\ClinicDoctor;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class DoctorResource extends Resource
{
    protected static ?string $model = ClinicDoctor::class;

    protected static ?string $modelLabel = 'doctor';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Manage Doctors';

    protected static string|UnitEnum|null $navigationGroup = 'Management';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Doctor name')->required()->maxLength(255),
            TextInput::make('specialization')->required()->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Doctor name')->searchable()->sortable(),
                TextColumn::make('specialization')->searchable()->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('This doctor will no longer be available for new reviews. Existing reviews will be preserved.'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDoctors::route('/'),
        ];
    }
}
