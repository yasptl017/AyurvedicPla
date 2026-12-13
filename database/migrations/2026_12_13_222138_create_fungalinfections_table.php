<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('fungalinfections', function (Blueprint $table) {
            $table->uuid('Id');
            $table->uuid('PatientHistoryId')->index();

            $table->string('Since')->nullable();
            $table->json('AffectedAreas')->nullable();
            $table->boolean('FamilyMemberAffected')->nullable()->default(false);
            $table->json('PreviousTreatments')->nullable();
            $table->string('PreviousTreatmentDuration')->nullable();
            $table->json('OngoingMedicines')->nullable();
            $table->json('MilkTimings')->nullable();
            $table->json('FoodHabits')->nullable();
            $table->text('Remark')->nullable();

            $table->dateTime('CreatedDate')->nullable();
            $table->uuid('CreatedBy')->nullable();
            $table->dateTime('ModifiedDate')->nullable()->useCurrent();
            $table->uuid('ModifiedBy')->nullable();
            $table->dateTime('DeletedDate')->nullable();
            $table->uuid('DeletedBy')->nullable();
            $table->boolean('IsDeleted')->nullable()->default(false);

            $table->primary(['Id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fungalinfections');
    }
};
