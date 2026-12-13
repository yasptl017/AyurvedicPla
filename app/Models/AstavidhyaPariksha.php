<?php

namespace App\Models;

use App\Casts\LegacyCheckboxList;
use App\Traits\AuditFields;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AstavidhyaPariksha extends Model
{
    use AuditFields, HasUuids;

    public $timestamps = false;

    protected $table = 'astavidhyaparikshas';

    protected $attributes = [
        'DeletedBy' => '0000-0000-0000-0000',
        'IsDeleted' => false,
    ];

    /** @var array<string, string> */
    public const NADI = [
        'vat' => 'વાત – ↑ HR ↓ Volume',
        'pit' => 'પિત – ↑ HR ↑ Volume',
        'kaf' => 'કફ – ↓ HR ↑ Volume',
        'kshina' => 'ક્ષીણ',
        'aam' => 'આમ',
    ];

    /** @var array<string, string> */
    public const MAL = [
        'soft' => 'Soft',
        'hard' => 'Hard',
        'ibs' => 'IBS',
    ];

    /** @var array<string, string> */
    public const MUTRA = [
        'samyak' => 'સમ્યક',
        'alpa' => 'અલ્પ',
        'vadhare' => 'વધારે',
    ];

    /** @var array<string, string> */
    public const JIHVA = [
        'saam' => 'સામ',
        'niraam' => 'નિરામ',
    ];

    /** @var array<string, string> */
    public const SPARSHA = [
        'ushna' => 'ઉષ્ણ',
        'sheet' => 'શીત',
    ];

    /** @var array<string, string> */
    public const KSHUDHA = [
        'sam' => 'શમ',
        'visham' => 'વિષમ',
        'tikshna' => 'તીક્ષ્ણ',
        'mand' => 'મંદ',
    ];

    /** @var array<string, string> */
    public const NINDRA = [
        'samyak' => 'સમ્યક',
        'madhyam' => 'મધ્યમ',
        'alpa' => 'અલ્પ',
    ];

    /** @var array<string, string> */
    public const AARTAV = [
        'scanty' => 'Scanty',
        'moderate' => 'Moderate',
        'excessive' => 'Excessive',
    ];

    public function patientHistory(): BelongsTo
    {
        return $this->belongsTo(PatientHistory::class, 'PatientHistoryId');
    }

    /**
     * @param  array<int, string>|null  $values
     * @param  array<string, string>  $options
     */
    public static function labelsFor(?array $values, array $options): string
    {
        return collect($values ?? [])
            ->map(fn (string $value): string => $options[$value] ?? $value)
            ->implode(', ');
    }

    protected function casts(): array
    {
        return [
            'Nadi' => LegacyCheckboxList::class,
            'Mal' => LegacyCheckboxList::class,
            'Mutra' => LegacyCheckboxList::class,
            'Jihva' => LegacyCheckboxList::class,
            'Sparsha' => LegacyCheckboxList::class,
            'Kshudha' => LegacyCheckboxList::class,
            'Nindra' => LegacyCheckboxList::class,
            'AartavRegular' => LegacyCheckboxList::class,
            'AartavIrregular' => LegacyCheckboxList::class,
            'IsDeleted' => 'boolean',
        ];
    }
}
