<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('reminder_email_consented_at')->nullable();
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->uuid('reminder_request_id')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
        });

        DB::statement("CREATE INDEX appointments_pending_reminders ON appointments (tenant_id, starts_at) WHERE reminder_request_id IS NULL AND status IN ('scheduled', 'confirmed')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX appointments_pending_reminders');

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn(['reminder_request_id', 'reminder_sent_at']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('reminder_email_consented_at');
        });
    }
};
