<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('professionals', function (Blueprint $table) {
            $table->decimal('commission_rate', 5, 2)->default(0);
        });

        DB::statement('ALTER TABLE professionals ADD CONSTRAINT professionals_commission_rate_check CHECK (commission_rate BETWEEN 0 AND 100)');

        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('professional_id');
            $table->foreignId('financial_entry_id')->unique();
            $table->decimal('rate', 5, 2);
            $table->decimal('base_amount', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->timestamp('earned_at');

            $table->foreign(['tenant_id', 'professional_id'])->references(['tenant_id', 'id'])->on('professionals')->restrictOnDelete();
            $table->foreign(['tenant_id', 'financial_entry_id'])->references(['tenant_id', 'id'])->on('financial_entries')->restrictOnDelete();
            $table->index(['tenant_id', 'earned_at', 'id']);
            $table->index(['tenant_id', 'professional_id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE commissions ADD CONSTRAINT commissions_amount_check CHECK (
                rate > 0 AND rate <= 100
                AND base_amount > 0 AND base_amount < 10000000000
                AND amount > 0 AND amount = round(base_amount * rate / 100, 2)
                AND currency ~ '^[A-Z]{3}$'
            )
            SQL);

        Schema::create('commission_rate_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('professional_id');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->decimal('previous_rate', 5, 2);
            $table->decimal('new_rate', 5, 2);
            $table->timestamp('occurred_at');

            $table->foreign(['tenant_id', 'professional_id'])->references(['tenant_id', 'id'])->on('professionals')->restrictOnDelete();
            $table->index(['tenant_id', 'professional_id', 'occurred_at']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE commission_rate_changes ADD CONSTRAINT commission_rate_changes_rate_check CHECK (
                previous_rate BETWEEN 0 AND 100 AND new_rate BETWEEN 0 AND 100 AND new_rate <> previous_rate
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_rate_changes');
        Schema::dropIfExists('commissions');

        DB::statement('ALTER TABLE professionals DROP CONSTRAINT professionals_commission_rate_check');
        Schema::table('professionals', function (Blueprint $table) {
            $table->dropColumn('commission_rate');
        });
    }
};
