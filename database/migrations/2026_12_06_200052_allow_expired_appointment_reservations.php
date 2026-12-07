<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceChecks(includeExpired: true);

        DB::statement(<<<'SQL'
            CREATE INDEX appointments_pending_confirmation_due_index
            ON appointments (tenant_id, public_booking_confirmation_due_at)
            WHERE status = 'scheduled' AND public_booking_confirmation_due_at IS NOT NULL
            SQL);
    }

    public function down(): void
    {
        $this->replaceChecks(includeExpired: false);

        DB::statement('DROP INDEX appointments_pending_confirmation_due_index');
    }

    private function replaceChecks(bool $includeExpired): void
    {
        $statuses = "'scheduled', 'confirmed', 'in_progress', 'completed', 'canceled', 'no_show'";
        $targets = "'confirmed'";

        if ($includeExpired) {
            $statuses .= ", 'expired'";
            $targets .= ", 'expired'";
        }

        DB::statement("
            ALTER TABLE appointments
            DROP CONSTRAINT appointments_status_check,
            ADD CONSTRAINT appointments_status_check CHECK (status IN ({$statuses}))
        ");

        DB::statement("
            ALTER TABLE appointment_status_changes
            DROP CONSTRAINT appointment_status_changes_status_check,
            DROP CONSTRAINT appointment_status_changes_actor_check,
            ADD CONSTRAINT appointment_status_changes_status_check CHECK (
                previous_status IN ({$statuses}) AND new_status IN ({$statuses}) AND previous_status <> new_status
            ),
            ADD CONSTRAINT appointment_status_changes_actor_check CHECK (
                actor_id IS NOT NULL OR (previous_status = 'scheduled' AND new_status IN ({$targets}))
            )
        ");
    }
};
