<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('sku', 64);
            $table->string('description', 500)->nullable();
            $table->decimal('price', 12, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'sku']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'name']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE products
                ADD CONSTRAINT products_sku_check CHECK (sku ~ '^[A-Z0-9][A-Z0-9._-]*$'),
                ADD CONSTRAINT products_price_check CHECK (price >= 0 AND price < 10000000000)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
