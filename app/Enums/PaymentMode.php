<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentMode: string implements HasLabel
{
    case Cash = 'cash';
    case Online = 'online';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Online => 'Online',
        };
    }
}
