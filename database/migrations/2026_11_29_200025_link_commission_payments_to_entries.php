<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commissions', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id', 'currency', 'amount'], 'commissions_payment_reference_unique');
        });

        Schema::table('financial_entries', function (Blueprint $table) {
            $table->foreignId('commission_id')->nullable()->unique();
            $table->foreign(['tenant_id', 'commission_id', 'currency', 'amount'], 'financial_entries_commission_payment_foreign')
                ->references(['tenant_id', 'id', 'currency', 'amount'])->on('commissions')->restrictOnDelete()->restrictOnUpdate();
        });

        DB::statement("ALTER TABLE financial_entries ADD CONSTRAINT financial_entries_commission_expense_check CHECK (commission_id IS NULL OR type = 'expense')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE financial_entries DROP CONSTRAINT financial_entries_commission_expense_check');

        Schema::table('financial_entries', function (Blueprint $table) {
            $table->dropForeign('financial_entries_commission_payment_foreign');
            $table->dropUnique(['commission_id']);
            $table->dropColumn('commission_id');
        });

        Schema::table('commissions', function (Blueprint $table) {
            $table->dropUnique('commissions_payment_reference_unique');
        });
    }
};
