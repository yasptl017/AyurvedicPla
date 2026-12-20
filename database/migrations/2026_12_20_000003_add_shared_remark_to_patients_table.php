<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->text('Remark')->nullable();
        });

        DB::table('patients')->update([
            'Remark' => DB::table('patienthistories')
                ->select('Remark')
                ->whereColumn('PatientId', 'patients.Id')
                ->whereNull('DeletedDate')
                ->whereNotNull('Remark')
                ->whereRaw('TRIM(Remark) <> ?', [''])
                ->orderByDesc('CreatedDate')
                ->orderByDesc('Id')
                ->limit(1),
        ]);
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('Remark');
        });
    }
};
