<?php

use App\Filament\App\Resources\Patients\Pages\ListPatients;
use App\Filament\App\Resources\Patients\Tables\PatientsTable;
use App\Models\Patient;
use Filament\Tables\Table;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('puts awaiting patients first and sorts the remaining patients by latest visit time', function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

    // These dates represent the visit aggregates selected by the patients table.
    Schema::create('patients', function (Blueprint $table) {
        $table->string('Id')->primary();
        $table->dateTime('CreatedDate')->nullable();
        $table->dateTime('last_visit_date')->nullable();
        $table->dateTime('awaiting_created_date')->nullable();
        $table->unsignedInteger('active_awaiting_count')->default(0);
        $table->softDeletes('DeletedDate');
    });
    DB::table('patients')->insert([
        ['Id' => 'returning', 'CreatedDate' => '2025-01-01 09:00:00', 'last_visit_date' => '2026-12-20 15:00:00', 'awaiting_created_date' => null],
        ['Id' => 'new', 'CreatedDate' => '2026-12-20 14:00:00', 'last_visit_date' => null, 'awaiting_created_date' => null],
        ['Id' => 'waiting', 'CreatedDate' => '2024-01-01 09:00:00', 'last_visit_date' => '2026-12-19 09:00:00', 'awaiting_created_date' => '2026-12-20 13:00:00'],
        ['Id' => 'seen-after-arrival', 'CreatedDate' => '2025-01-01 09:00:00', 'last_visit_date' => '2026-12-20 12:00:00', 'awaiting_created_date' => '2026-12-20 10:00:00'],
        ['Id' => 'waiting-first-visit', 'CreatedDate' => '2026-12-19 09:00:00', 'last_visit_date' => null, 'awaiting_created_date' => '2026-12-20 11:00:00'],
        ['Id' => 'yesterday', 'CreatedDate' => '2026-12-19 15:00:00', 'last_visit_date' => null, 'awaiting_created_date' => null],
    ]);

    $table = PatientsTable::configure(Table::make(new ListPatients));
    $ordered = fn () => $table->getDefaultSort(Patient::query(), 'desc')->pluck('Id')->all();

    expect($ordered())->toBe(['returning', 'new', 'waiting', 'seen-after-arrival', 'waiting-first-visit', 'yesterday']);

    DB::table('patients')->where('Id', 'waiting')->update(['awaiting_created_date' => '2026-12-20 16:00:00']);
    expect($ordered()[0])->toBe('waiting');

    DB::table('patients')->where('Id', 'yesterday')->update(['last_visit_date' => '2026-12-21 09:00:00']);
    expect($ordered()[0])->toBe('yesterday');

    DB::table('patients')->whereIn('Id', ['waiting', 'waiting-first-visit'])->update(['active_awaiting_count' => 1]);
    expect($ordered())->toBe(['waiting', 'waiting-first-visit', 'yesterday', 'returning', 'new', 'seen-after-arrival']);

    DB::table('patients')->where('Id', 'waiting')->update(['active_awaiting_count' => 0]);
    expect($ordered())->toBe(['waiting-first-visit', 'yesterday', 'waiting', 'returning', 'new', 'seen-after-arrival']);
});
