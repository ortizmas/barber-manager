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
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('appointment_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('appointment_id');
            $table->foreignId('branch_id');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('previous_status', 20);
            $table->string('new_status', 20);
            $table->timestamp('occurred_at');

            $table->foreign(['tenant_id', 'appointment_id'])
                ->references(['tenant_id', 'id'])->on('appointments')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'])
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->index(['tenant_id', 'appointment_id', 'occurred_at']);
            $table->index(['tenant_id', 'branch_id']);
            $table->index('actor_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE appointment_status_changes ADD CONSTRAINT appointment_status_changes_status_check
            CHECK (
                previous_status IN ('scheduled', 'confirmed', 'in_progress', 'completed', 'canceled', 'no_show')
                AND new_status IN ('scheduled', 'confirmed', 'in_progress', 'completed', 'canceled', 'no_show')
                AND previous_status <> new_status
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_status_changes');

        Schema::table('appointments', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
        });
    }
};
