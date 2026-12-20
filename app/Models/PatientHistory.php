<?php

namespace App\Models;

use App\Enums\PaymentMode;
use App\Traits\AuditFields;
use Guava\Calendar\Contracts\Eventable;
use Guava\Calendar\ValueObjects\CalendarEvent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class PatientHistory extends Model implements Eventable
{
    use AuditFields, HasUuids;

    protected $table = 'patienthistories';

    protected $attributes = [
        'ConsultationFee' => 0.0,
        'MedicinesFee' => 0.0,
    ];

    protected static function booted(): void
    {
        static::created(function (self $history): void {
            $clinicId = $history->patient?->ClinicId
                ?? Patient::query()->where('Id', $history->PatientId)->value('ClinicId');

            AwaitingPatientEntry::removeForClinicAndPatientOnDate(
                clinicId: $clinicId,
                patientId: $history->PatientId,
                date: $history->CreatedDate,
            );
        });
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'PatientId');
    }

    public function reviewers(): BelongsToMany
    {
        return $this->belongsToMany(ClinicDoctor::class, 'patient_history_reviewers', 'patient_history_id', 'clinic_doctor_id')
            ->withTrashed();
    }

    public function diseases(): BelongsToMany
    {
        return $this->belongsToMany(Disease::class, 'patienthistorydiseases', 'PatientHistoryId', 'DiseaseId')->withPivot([
            'DiseaseId',
            'DiseaseTypeId',
        ])->using(PatientHistoryDisease::class);
    }

    public function symptoms(): BelongsToMany
    {
        return $this->belongsToMany(Symptom::class, 'patienthistorysymptoms', 'PatientHistoryId', 'SymptomId')->using(PatientHistorySymptom::class);
    }

    public function womenHistory(): HasOne
    {
        return $this->hasOne(WomenHistory::class, 'PatientHistoryId');
    }

    public function vital(): HasOne
    {
        return $this->hasOne(PatientHistoryVital::class, 'PatientHistoryId');
    }

    public function clinic(): HasOneThrough
    {
        return $this->hasOneThrough(Clinic::class, Patient::class, 'Id', 'Id', 'PatientId', 'ClinicId');
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(PatientHistoryMedicine::class, 'PatientHistoryId', 'Id');

    }

    public function modernSymptoms(): BelongsToMany
    {
        return $this->belongsToMany(ModernSymptom::class, 'patienthistorymodernsymptom', 'PatientHistoryId', 'SymptomId')->using(PatientHistoryModernSymptom::class);
    }

    public function hetuPariksa(): HasOne
    {
        return $this->hasOne(HetuPariksa::class, 'PatientHistoryId')->select(['Id', 'PatientHistoryId', 'Responses']);
    }

    public function panchakarmas(): BelongsToMany
    {
        return $this->belongsToMany(Panchakarma::class, 'patienthistorypanchakarmas', 'PatientHistoryId', 'PanchakarmaId')->using(PatientHistoryPanchakarma::class)->withPivot('Detail');

    }

    public function patientHistoryPanchakarmas(): HasMany
    {
        return $this->hasMany(PatientHistoryPanchakarma::class, 'PatientHistoryId');
    }

    public function patientFiles(): HasMany
    {
        return $this->hasMany(PatientFile::class, 'patient_history_id');
    }

    public function sketches(): HasMany
    {
        return $this->hasMany(Sketch::class, 'patient_history_id');
    }

    public function captures(): HasMany
    {
        return $this->hasMany(ImageCapture::class, 'patient_history_id');
    }

    public function patientRecords(): HasMany
    {
        return $this->hasMany(PatientRecord::class, 'patient_history_id');
    }

    public function rogaPariksa(): HasOne
    {
        return $this->hasOne(RogaPariksa::class);
    }

    public function astavidhyaPariksha(): HasOne
    {
        return $this->hasOne(AstavidhyaPariksha::class, 'PatientHistoryId');
    }

    public function fungalInfection(): HasOne
    {
        return $this->hasOne(FungalInfection::class, 'PatientHistoryId');
    }

    public function toCalendarEvent(): CalendarEvent
    {
        return CalendarEvent::make($this)
            ->title($this->patient
                ? "{$this->patient->FirstName} {$this->patient->LastName}"
                : 'Unknown Patient')
            ->action('edit')
            ->allDay()
            ->start($this->NextAppointmentDate)
            ->end($this->NextAppointmentDate);
    }

    protected function casts(): array
    {
        return [
            'IsHetuPariksa' => 'boolean',
            'IsLaboratoryReport' => 'boolean',
            'IsPanchakarma' => 'boolean',
            'IsRogaPariksa' => 'boolean',
            'IsVital' => 'boolean',
            'IsWomenHistory' => 'boolean',
            'IsImages' => 'boolean',
            'IsAstavidhyaPariksha' => 'boolean',
            'NextAppointmentDate' => 'datetime',
            'ConsultationFeePaymentMode' => PaymentMode::class,
            'MedicinesFeePaymentMode' => PaymentMode::class,
        ];
    }
}
