<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_tenant_id_foreign, ADD CONSTRAINT users_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT');

        Schema::table('users', function (Blueprint $table): void {
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
        });

        Schema::table('support_sessions', fn (Blueprint $table) => $table->unique(['tenant_id', 'id']));

        foreach (['report_exports', 'appointment_status_changes'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignId('support_session_id')->nullable();
                $table->foreign(['tenant_id', 'support_session_id'])
                    ->references(['tenant_id', 'id'])->on('support_sessions')->restrictOnDelete();
            });
        }

        Schema::table('appointments', fn (Blueprint $table) => $table->string('public_booking_contact_key', 64)->nullable());
        DB::statement("CREATE INDEX appointments_pending_contact_index ON appointments (tenant_id, public_booking_contact_key) WHERE status = 'scheduled' AND public_booking_contact_key IS NOT NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX appointments_pending_contact_index');
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn('public_booking_contact_key'));

        foreach (['report_exports', 'appointment_status_changes'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropForeign(['tenant_id', 'support_session_id']);
                $table->dropColumn('support_session_id');
            });
        }

        Schema::table('support_sessions', fn (Blueprint $table) => $table->dropUnique(['tenant_id', 'id']));
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_tenant_id_foreign, ADD CONSTRAINT users_tenant_id_foreign FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE SET NULL');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['app_authentication_secret', 'app_authentication_recovery_codes']));
    }
};
