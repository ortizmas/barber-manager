<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id');
            $table->foreignId('customer_id');
            $table->foreignId('professional_id');
            $table->foreignId('service_id');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 20)->default('scheduled');
            $table->decimal('price', 12, 2);
            $table->string('currency', 3);
            $table->timestamps();

            foreach (['branch_id' => 'branches', 'customer_id' => 'customers', 'professional_id' => 'professionals', 'service_id' => 'services'] as $key => $tableName) {
                $table->foreign(['tenant_id', $key])
                    ->references(['tenant_id', 'id'])->on($tableName)->restrictOnDelete();
            }

            $table->index(['tenant_id', 'branch_id', 'starts_at']);
            $table->index(['tenant_id', 'professional_id', 'starts_at']);
            $table->index(['tenant_id', 'customer_id', 'starts_at']);
            $table->index(['tenant_id', 'service_id']);
        });

        DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_interval_check CHECK (starts_at < ends_at)');
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_status_check CHECK (status IN ('scheduled', 'confirmed', 'in_progress', 'completed', 'canceled', 'no_show'))");
        DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_price_check CHECK (price >= 0 AND price < 10000000000)');
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');

        Schema::table('customers', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
        });
    }
};
