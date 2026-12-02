<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->date('payment_due_on')->nullable();
            $table->timestamp('payment_required_at')->nullable();
            $table->foreignId('payment_required_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_payment_control_check CHECK (
                (payment_due_on IS NULL AND payment_required_at IS NULL AND payment_required_by IS NULL)
                OR (payment_due_on IS NOT NULL AND payment_due_on BETWEEN starts_on AND ends_on
                    AND payment_required_at IS NOT NULL AND payment_required_by IS NOT NULL)
            )
            SQL);
        DB::statement('DROP INDEX subscription_checkouts_one_payable');
        DB::statement("CREATE UNIQUE INDEX subscription_checkouts_one_payable ON subscription_checkouts (subscription_id, live_mode) WHERE status <> 'expired'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX subscription_checkouts_one_payable');
        DB::statement("CREATE UNIQUE INDEX subscription_checkouts_one_payable ON subscription_checkouts (subscription_id) WHERE status <> 'expired'");

        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT subscriptions_payment_control_check');

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_required_by');
            $table->dropColumn(['payment_due_on', 'payment_required_at']);
        });
    }
};
