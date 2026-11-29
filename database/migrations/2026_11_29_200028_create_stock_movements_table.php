<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id');
            $table->foreignId('product_id');
            $table->foreignId('supplier_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('request_id');
            $table->string('type', 8);
            $table->integer('quantity');
            $table->date('occurred_on');
            $table->string('reason');
            $table->timestamps();

            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'])->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->foreign(['tenant_id', 'supplier_id'])->references(['tenant_id', 'id'])->on('suppliers')->restrictOnDelete();
            $table->unique(['tenant_id', 'request_id']);
            $table->index(['tenant_id', 'occurred_on', 'id']);
            $table->index(['tenant_id', 'branch_id', 'product_id']);
            $table->index(['tenant_id', 'product_id']);
            $table->index(['tenant_id', 'supplier_id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE stock_movements
                ADD CONSTRAINT stock_movements_type_check CHECK (type IN ('inbound', 'outbound')),
                ADD CONSTRAINT stock_movements_quantity_check CHECK (quantity > 0),
                ADD CONSTRAINT stock_movements_supplier_check CHECK (supplier_id IS NULL OR type = 'inbound'),
                ADD CONSTRAINT stock_movements_reason_check CHECK (btrim(reason) <> '')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
