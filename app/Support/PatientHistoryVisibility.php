<?php

namespace App\Support;

use Filament\Facades\Filament;

class PatientHistoryVisibility
{
    public const FORMS = [
        'info' => 'Info',
        'vital' => 'Vital',
        'gynec' => 'Gynec History',
        'panchakarma' => 'Panchakarma',
        'roga_pariksa' => 'RogaPariska',
        'hetu_pariksa' => 'HetuPariksa',
        'astavidhya_pariksha' => 'Astavidhya Pariksha',
        'fungal_infection' => 'Fungal Infection',
        'patient_reports' => 'Patient Reports',
        'sketches' => 'Sketches',
        'captures' => 'Capture Photos',
        'patient_files' => 'Patient Files',
    ];

    public static function visibleForms(): array
    {
        $hidden = Filament::getTenant()?->getAttribute('HiddenHistoryForms') ?? [];

        return array_diff_key(self::FORMS, array_flip($hidden));
    }

    public static function isVisible(string $form): bool
    {
        return array_key_exists($form, self::visibleForms());
    }
}
