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
            $table->string('confirmation_token_hash', 64)->nullable();
            $table->timestamp('confirmation_expires_at')->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE appointments ADD CONSTRAINT appointments_confirmation_fields_check
            CHECK ((confirmation_token_hash IS NULL) = (confirmation_expires_at IS NULL))
            SQL);

        Schema::table('appointment_status_changes', function (Blueprint $table) {
            $table->unsignedBigInteger('actor_id')->nullable()->change();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE appointment_status_changes ADD CONSTRAINT appointment_status_changes_actor_check
            CHECK (actor_id IS NOT NULL OR (previous_status = 'scheduled' AND new_status = 'confirmed'))
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE appointment_status_changes DROP CONSTRAINT appointment_status_changes_actor_check');

        Schema::table('appointment_status_changes', function (Blueprint $table) {
            $table->unsignedBigInteger('actor_id')->nullable(false)->change();
        });

        DB::statement('ALTER TABLE appointments DROP CONSTRAINT appointments_confirmation_fields_check');

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn(['confirmation_token_hash', 'confirmation_expires_at']);
        });
    }
};
