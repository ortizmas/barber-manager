<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('branch_id');
            $table->uuid('request_id');
            $table->string('currency', 3);
            $table->decimal('opening_amount', 12, 2);
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('opened_at');
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->decimal('counted_amount', 12, 2)->nullable();
            $table->decimal('expected_amount', 20, 2)->nullable();
            $table->decimal('difference_amount', 20, 2)->nullable();
            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->unique(['tenant_id', 'branch_id', 'currency', 'id']);
            $table->unique(['tenant_id', 'request_id']);
            $table->index(['tenant_id', 'opened_at']);
        });

        DB::statement('CREATE UNIQUE INDEX cash_sessions_open_branch_unique ON cash_sessions (tenant_id, branch_id) WHERE closed_at IS NULL');
        DB::statement(<<<'SQL'
            ALTER TABLE cash_sessions
            ADD CONSTRAINT cash_sessions_opening_check CHECK (opening_amount >= 0 AND opening_amount < 10000000000 AND currency ~ '^[A-Z]{3}$'),
            ADD CONSTRAINT cash_sessions_closing_check CHECK (
                (closed_at IS NULL AND closed_by IS NULL AND counted_amount IS NULL AND expected_amount IS NULL AND difference_amount IS NULL)
                OR (closed_at IS NOT NULL AND closed_at >= opened_at AND closed_by IS NOT NULL AND counted_amount IS NOT NULL
                    AND counted_amount >= 0 AND counted_amount < 10000000000 AND expected_amount IS NOT NULL
                    AND difference_amount IS NOT NULL AND difference_amount = counted_amount - expected_amount)
            )
            SQL);

        Schema::table('financial_entries', function (Blueprint $table) {
            $table->foreignId('cash_session_id')->nullable();
            $table->foreign(['tenant_id', 'branch_id', 'currency', 'cash_session_id'], 'financial_entries_cash_session_foreign')
                ->references(['tenant_id', 'branch_id', 'currency', 'id'])->on('cash_sessions')->restrictOnDelete();
            $table->index(['tenant_id', 'cash_session_id']);
        });
    }

    public function down(): void
    {
        Schema::table('financial_entries', function (Blueprint $table) {
            $table->dropForeign('financial_entries_cash_session_foreign');
            $table->dropIndex(['tenant_id', 'cash_session_id']);
            $table->dropColumn('cash_session_id');
        });

        Schema::dropIfExists('cash_sessions');
    }
};
