<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_categories', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id', 'type']);
        });
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('financial_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('branch_id');
            $table->foreignId('financial_category_id');
            $table->foreignId('payment_method_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('request_id');
            $table->string('type', 10);
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3);
            $table->date('occurred_on');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'payment_method_id'])->references(['tenant_id', 'id'])->on('payment_methods')->restrictOnDelete();
            $table->foreign(['tenant_id', 'financial_category_id', 'type'], 'financial_entries_category_foreign')
                ->references(['tenant_id', 'id', 'type'])->on('financial_categories')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['tenant_id', 'request_id']);
            $table->index(['tenant_id', 'occurred_on', 'id']);
            $table->index(['tenant_id', 'branch_id']);
            $table->index(['tenant_id', 'financial_category_id']);
            $table->index(['tenant_id', 'payment_method_id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE financial_entries
            ADD CONSTRAINT financial_entries_amount_check CHECK (amount > 0 AND amount < 10000000000),
            ADD CONSTRAINT financial_entries_currency_check CHECK (currency ~ '^[A-Z]{3}$'),
            ADD CONSTRAINT financial_entries_void_check CHECK (
                (voided_at IS NULL AND voided_by IS NULL AND void_reason IS NULL)
                OR (voided_at IS NOT NULL AND voided_by IS NOT NULL AND void_reason IS NOT NULL AND btrim(void_reason) <> '')
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_entries');
        Schema::table('financial_categories', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id', 'type']);
        });
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
        });
    }
};
