<?php

namespace App\Models;

use App\Traits\AuditFields;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FungalInfection extends Model
{
    use AuditFields, HasUuids;

    public $timestamps = false;

    protected $table = 'fungalinfections';

    protected $attributes = [
        'DeletedBy' => '0000-0000-0000-0000',
        'IsDeleted' => false,
    ];

    /** @var array<string, string> */
    public const AFFECTED_AREAS = [
        'sandhal' => 'સાંધળ',
        'hath' => 'હાથ',
        'pag' => 'પગ',
        'pet' => 'પેટ',
        'pith' => 'પીઠ',
        'mathu' => 'માથું',
        'modhe' => 'મોઢે',
        'besvani_jagya' => 'બેસવાની જગ્યા પર',
    ];

    /** @var array<string, string> */
    public const PREVIOUS_TREATMENTS = [
        'allopathy' => 'Allopathy',
        'homeopathy' => 'Homeopathy',
        'ayurvedic' => 'Ayurvedic',
    ];

    /** @var array<string, string> */
    public const ONGOING_MEDICINES = [
        'bp' => 'BP',
        'diabetes' => 'Diabetes',
        'anya' => 'અન્ય',
        'kabjiyat' => 'કબજિયાત',
        'acidity' => 'Acidity',
    ];

    /** @var array<string, string> */
    public const MILK_TIMINGS = [
        'savar' => 'સવાર',
        'bapor' => 'બપોર',
        'sanj' => 'સાંજ',
    ];

    /** @var array<string, string> */
    public const FOOD_HABITS = [
        'gol' => 'ગોળ',
        'mithai' => 'મીઠાઈ',
        'soda' => 'સોડા',
        'icecream' => 'આઇસ્ક્રીમ',
        'dahi' => 'દહીં',
        'athana' => 'અથાણા',
        'khaman_dhokla' => 'ખમણઢોકળા',
        'cha' => 'ચા',
        'bajro' => 'બાજરો',
        'dungli' => 'ડુંગળી',
        'lasan' => 'લસણ',
        'limbu' => 'લીંબુ',
        'ambli' => 'આંબલી',
        'khati_chhash' => 'ખાટી છાશ',
    ];

    public function patientHistory(): BelongsTo
    {
        return $this->belongsTo(PatientHistory::class, 'PatientHistoryId');
    }

    /**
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
            'AffectedAreas' => 'array',
            'FamilyMemberAffected' => 'boolean',
            'PreviousTreatments' => 'array',
            'OngoingMedicines' => 'array',
            'MilkTimings' => 'array',
            'FoodHabits' => 'array',
            'IsDeleted' => 'boolean',
        ];
    }
}
