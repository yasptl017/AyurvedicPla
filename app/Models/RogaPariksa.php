<?php

namespace App\Models;

use App\Casts\LegacyCheckboxList;
use App\Traits\AuditFields;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class RogaPariksa extends Model
{
    use AuditFields, HasUuids;

    protected $table = 'rogapariksas';

    protected $attributes = [
        'DeletedBy' => '',
        'IsDeleted' => false,
    ];

    /** @var array<string, string> */
    public const AGNI = ['Sama' => 'Sama', 'Vishama' => 'Vishama', 'Tikshna' => 'Tikshna', 'Manda' => 'Manda'];

    /** @var array<string, string> */
    public const AMA_PAKWA = ['Ama' => 'Ama', 'Pakwa' => 'Pakwa'];

    /** @var array<string, string> */
    public const VYADHI_ONSET = ['chirakaari' => 'Chirakaari', 'aasukaari' => 'Aasukaari'];

    /** @var array<string, string> */
    public const VYADHI_SEVERITY = ['mrudu' => 'Mrudu', 'daaruna' => 'Daaruna'];

    /** @var array<string, string> */
    public const VYADHI_CHRONICITY = ['naveena' => 'Naveena', 'jeerna' => 'Jeerna'];

    /** @var array<string, string> */
    public const VYADHI_STATE = ['saama' => 'SAAMA', 'niraama' => 'NIRAAMA'];

    /** @var array<string, string> */
    public const VYADHI_DEPTH = ['Utthana' => 'UTTHANA', 'Gambhira' => 'GAMBHIRA'];

    /** @var array<string, string> */
    public const PROGNOSIS = [
        'saadhya' => 'Saadhya',
        'krichchhrasaadhya' => 'Krichchhrasaadhya',
        'yaapya' => 'Yaapya',
        'pratyaakheya' => 'Pratyaakheya',
        'asadhya' => 'Asadhya',
    ];

    /**
     * @param  array<int, string>|null  $values
     * @param  array<string, string>  $options
     */
    public static function labelsFor(?array $values, array $options): string
    {
        $lookup = collect($options)->mapWithKeys(fn (string $label, string $key): array => [strtolower($key) => $label]);

        return collect($values ?? [])
            ->map(fn (string $value): string => $lookup[strtolower($value)] ?? $value)
            ->implode(', ');
    }

    protected function casts(): array
    {
        return [
            'Agni' => LegacyCheckboxList::class,
            'Udbhavasthana' => LegacyCheckboxList::class,
            'Adhishthana' => LegacyCheckboxList::class,
            'Vyadhi_swarupa1' => LegacyCheckboxList::class,
            'Vyadhi_swarupa2' => LegacyCheckboxList::class,
            'Vyadhi_swarupa3' => LegacyCheckboxList::class,
            'Vyadhi_avastha1' => LegacyCheckboxList::class,
            'Vyadhi_avastha2' => LegacyCheckboxList::class,
            'Prognosis' => LegacyCheckboxList::class,
            'Vat' => 'boolean',
            'Pit' => 'boolean',
            'Kaf' => 'boolean',
            'Rasa' => 'boolean',
            'Rakta' => 'boolean',
            'Mansa' => 'boolean',
            'Meda' => 'boolean',
            'Asthi' => 'boolean',
            'Majja' => 'boolean',
            'Shukra' => 'boolean',
            'Stanya' => 'boolean',
            'Raja' => 'boolean',
            'Kandara' => 'boolean',
            'Sira' => 'boolean',
            'Dhamani' => 'boolean',
            'Twacha' => 'boolean',
            'Snau' => 'boolean',
            'Poorisha' => 'boolean',
            'Mootra' => 'boolean',
            'Sweda' => 'boolean',
            'Kapha' => 'boolean',
            'Pitta' => 'boolean',
            'Khamala' => 'boolean',
            'Kesha' => 'boolean',
            'Nakha' => 'boolean',
            'Akshisneha' => 'boolean',
            'Loma' => 'boolean',
            'Shmashru' => 'boolean',
            'Sanaga' => 'boolean',
            'Vimargagamana' => 'boolean',
            'Atipravrutti' => 'boolean',
            'Sira_granthi' => 'boolean',
            'Koshtha' => 'boolean',
            'Shakha' => 'boolean',
            'Marma' => 'boolean',
            'IsDeleted' => 'boolean',
        ];
    }
}
