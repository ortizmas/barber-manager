<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_schedules', fn (Blueprint $table) => $table->date('work_date')->nullable());
        DB::statement('ALTER TABLE work_schedules ADD CONSTRAINT work_schedules_work_date_check CHECK (work_date IS NULL OR EXTRACT(ISODOW FROM work_date) = weekday)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE work_schedules DROP CONSTRAINT work_schedules_work_date_check');
        Schema::table('work_schedules', fn (Blueprint $table) => $table->dropColumn('work_date'));
    }
};
