<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->unique(['tenant_id', 'branch_id', 'id']);
        });

        Schema::table('financial_entries', function (Blueprint $table) {
            $table->foreignId('appointment_id')->nullable()->unique();
            $table->foreign(['tenant_id', 'branch_id', 'appointment_id'])->references(['tenant_id', 'branch_id', 'id'])->on('appointments')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE financial_entries ADD CONSTRAINT financial_entries_appointment_income_check CHECK (appointment_id IS NULL OR type = 'income')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE financial_entries DROP CONSTRAINT financial_entries_appointment_income_check');

        Schema::table('financial_entries', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'branch_id', 'appointment_id']);
            $table->dropUnique(['appointment_id']);
            $table->dropColumn('appointment_id');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'branch_id', 'id']);
        });
    }
};
