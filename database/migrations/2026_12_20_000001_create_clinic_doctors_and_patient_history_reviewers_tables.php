<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_doctors', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('clinic_id');
            $table->string('name');
            $table->string('specialization');
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('clinic_id')->references('Id')->on('doctors')->cascadeOnDelete();
        });

        Schema::create('patient_history_reviewers', function (Blueprint $table) {
            $table->uuid('patient_history_id');
            $table->foreignId('clinic_doctor_id')->constrained()->cascadeOnDelete();

            $table->primary(['patient_history_id', 'clinic_doctor_id']);
            $table->foreign('patient_history_id')->references('Id')->on('patienthistories')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_history_reviewers');
        Schema::dropIfExists('clinic_doctors');
    }
};
