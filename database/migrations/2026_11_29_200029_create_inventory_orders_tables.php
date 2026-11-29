<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unique(['tenant_id', 'branch_id', 'product_id', 'id'], 'stock_movements_order_item_unique');
        });

        Schema::create('inventory_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id');
            $table->foreignId('supplier_id')->nullable();
            $table->foreignId('customer_id')->nullable();
            $table->foreignId('financial_entry_id')->unique();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('request_id');
            $table->char('request_hash', 64);
            $table->string('type', 8);
            $table->date('occurred_on');
            $table->string('currency', 3);
            $table->decimal('total', 12, 2);
            $table->timestamps();

            $table->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'supplier_id'])->references(['tenant_id', 'id'])->on('suppliers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'financial_entry_id'])->references(['tenant_id', 'id'])->on('financial_entries')->restrictOnDelete();
            $table->unique(['tenant_id', 'request_id']);
            $table->unique(['tenant_id', 'branch_id', 'id']);
            $table->index(['tenant_id', 'occurred_on', 'id']);
        });

        Schema::create('inventory_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('branch_id');
            $table->foreignId('inventory_order_id');
            $table->foreignId('product_id');
            $table->foreignId('stock_movement_id')->unique();
            $table->integer('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->timestamps();

            $table->foreign(['tenant_id', 'branch_id', 'inventory_order_id'], 'inventory_items_order_foreign')
                ->references(['tenant_id', 'branch_id', 'id'])->on('inventory_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id', 'product_id', 'stock_movement_id'], 'inventory_items_stock_movement_foreign')
                ->references(['tenant_id', 'branch_id', 'product_id', 'id'])->on('stock_movements')->restrictOnDelete();
            $table->foreign(['tenant_id', 'product_id'])->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
            $table->unique(['tenant_id', 'inventory_order_id', 'product_id'], 'inventory_items_order_product_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE inventory_orders
                ADD CONSTRAINT inventory_orders_party_check CHECK (
                    (type = 'purchase' AND supplier_id IS NOT NULL AND customer_id IS NULL)
                    OR (type = 'sale' AND supplier_id IS NULL)
                ),
                ADD CONSTRAINT inventory_orders_total_check CHECK (total > 0 AND total < 10000000000 AND currency ~ '^[A-Z]{3}$');
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE inventory_order_items
                ADD CONSTRAINT inventory_items_quantity_check CHECK (quantity > 0),
                ADD CONSTRAINT inventory_items_unit_price_check CHECK (unit_price >= 0 AND unit_price < 10000000000);
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_order_items');
        Schema::dropIfExists('inventory_orders');

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropUnique('stock_movements_order_item_unique');
        });
    }
};
