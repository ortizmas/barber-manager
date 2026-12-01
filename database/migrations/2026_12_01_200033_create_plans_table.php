<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->string('billing_interval', 8);
            $table->decimal('price', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE plans
                ADD CONSTRAINT plans_code_check CHECK (code ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
                ADD CONSTRAINT plans_interval_check CHECK (billing_interval IN ('monthly', 'annual')),
                ADD CONSTRAINT plans_price_check CHECK (price >= 0 AND price < 10000000000)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
