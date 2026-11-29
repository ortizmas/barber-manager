<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_categories', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_category_id');
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->decimal('price', 12, 2);
            $table->unsignedSmallInteger('duration_minutes');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign(['tenant_id', 'service_category_id'])
                ->references(['tenant_id', 'id'])->on('service_categories')->restrictOnDelete();
            $table->index(['tenant_id', 'service_category_id']);
            $table->unique(['tenant_id', 'name']);
        });

        DB::statement('ALTER TABLE services ADD CONSTRAINT services_price_check CHECK (price >= 0 AND price < 10000000000)');
        DB::statement('ALTER TABLE services ADD CONSTRAINT services_duration_minutes_check CHECK (duration_minutes BETWEEN 1 AND 1440)');
    }

    public function down(): void
    {
        Schema::dropIfExists('services');

        Schema::table('service_categories', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
        });
    }
};
