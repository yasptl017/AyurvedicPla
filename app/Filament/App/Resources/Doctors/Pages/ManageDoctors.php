<?php

namespace App\Filament\App\Resources\Doctors\Pages;

use App\Filament\App\Resources\Doctors\DoctorResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageDoctors extends ManageRecords
{
    protected static string $resource = DoctorResource::class;

    protected static ?string $title = 'Manage Doctors';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add doctor'),
        ];
    }
}
