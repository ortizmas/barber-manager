<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('code', 40);
            $table->string('type', 10);
            $table->decimal('discount_value', 12, 2);
            $table->string('currency', 3)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->integer('max_uses')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('coupon_id');
            $table->foreignId('financial_entry_id')->unique();
            $table->string('code', 40);
            $table->decimal('gross_amount', 12, 2);
            $table->decimal('discount_amount', 12, 2);
            $table->decimal('net_amount', 12, 2);
            $table->timestamps();

            $table->foreign(['tenant_id', 'coupon_id'])->references(['tenant_id', 'id'])->on('coupons')->restrictOnDelete();
            $table->foreign(['tenant_id', 'financial_entry_id'])->references(['tenant_id', 'id'])->on('financial_entries')->restrictOnDelete();
            $table->index(['tenant_id', 'coupon_id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE coupons
                ADD CONSTRAINT coupons_code_check CHECK (code ~ '^[A-Z0-9][A-Z0-9_-]*$'),
                ADD CONSTRAINT coupons_value_check CHECK (discount_value > 0 AND discount_value < 10000000000 AND
                    ((type = 'fixed' AND currency IS NOT NULL AND currency ~ '^[A-Z]{3}$') OR
                     (type = 'percentage' AND currency IS NULL AND discount_value < 100))),
                ADD CONSTRAINT coupons_dates_check CHECK (starts_on <= ends_on),
                ADD CONSTRAINT coupons_uses_check CHECK (max_uses > 0);
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE coupon_redemptions
                ADD CONSTRAINT coupon_redemptions_amounts_check CHECK (
                    discount_amount > 0 AND net_amount > 0 AND gross_amount < 10000000000 AND gross_amount = discount_amount + net_amount
                );
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
    }
};
