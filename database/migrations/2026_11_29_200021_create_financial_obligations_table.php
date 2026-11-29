<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_entries', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('financial_obligations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('branch_id');
            $table->foreignId('financial_category_id');
            $table->foreignId('financial_entry_id')->nullable()->unique();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('request_id');
            $table->string('type', 10);
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->date('due_on');
            $table->timestamp('canceled_at')->nullable();
            $table->foreignId('canceled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'financial_category_id', 'type'], 'financial_obligations_category_foreign')
                ->references(['tenant_id', 'id', 'type'])->on('financial_categories')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['tenant_id', 'financial_entry_id'])->references(['tenant_id', 'id'])->on('financial_entries')->restrictOnDelete();
            $table->unique(['tenant_id', 'request_id']);
            $table->index(['tenant_id', 'due_on', 'id']);
            $table->index(['tenant_id', 'branch_id']);
            $table->index(['tenant_id', 'financial_category_id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE financial_obligations
            ADD CONSTRAINT financial_obligations_amount_check CHECK (amount > 0 AND amount < 10000000000),
            ADD CONSTRAINT financial_obligations_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
            ADD CONSTRAINT financial_obligations_cancel_check CHECK (
                (canceled_at IS NULL AND canceled_by IS NULL AND cancel_reason IS NULL)
                OR (canceled_at IS NOT NULL AND canceled_by IS NOT NULL AND cancel_reason IS NOT NULL
                    AND btrim(cancel_reason) <> '' AND financial_entry_id IS NULL)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_obligations');

        Schema::table('financial_entries', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
        });
    }
};
