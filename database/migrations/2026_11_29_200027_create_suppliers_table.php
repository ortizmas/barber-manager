<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('cnpj', 14)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'cnpj']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'name']);
        });

        DB::statement("ALTER TABLE suppliers ADD CONSTRAINT suppliers_cnpj_check CHECK (cnpj ~ '^[A-Z0-9]{12}[0-9]{2}$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
