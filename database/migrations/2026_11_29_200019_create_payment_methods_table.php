<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('type', 20);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE payment_methods ADD CONSTRAINT payment_methods_type_check
            CHECK (type IN ('cash', 'pix', 'credit_card', 'debit_card', 'bank_transfer', 'bank_slip', 'other'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
