<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_status_changes', function (Blueprint $table) {
            $table->string('reason')->nullable();
        });

        Schema::create('appointment_reschedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('appointment_id');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('previous_branch_id');
            $table->foreignId('branch_id');
            $table->foreignId('previous_professional_id');
            $table->foreignId('professional_id');
            $table->timestamp('previous_starts_at');
            $table->timestamp('previous_ends_at');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('previous_status', 20);
            $table->string('new_status', 20);
            $table->timestamp('occurred_at');

            foreach ([
                'appointment_id' => 'appointments',
                'previous_branch_id' => 'branches',
                'branch_id' => 'branches',
                'previous_professional_id' => 'professionals',
                'professional_id' => 'professionals',
            ] as $key => $tableName) {
                $table->foreign(['tenant_id', $key])
                    ->references(['tenant_id', 'id'])->on($tableName)->restrictOnDelete();
                $table->index(['tenant_id', $key]);
            }

            $table->index('actor_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE appointment_reschedules ADD CONSTRAINT appointment_reschedules_period_check
            CHECK (previous_starts_at < previous_ends_at AND starts_at < ends_at)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_reschedules');

        Schema::table('appointment_status_changes', function (Blueprint $table) {
            $table->dropColumn('reason');
        });
    }
};
