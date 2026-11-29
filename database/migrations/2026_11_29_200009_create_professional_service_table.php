<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['professionals', 'services'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->unique(['tenant_id', 'id']);
            });
        }

        Schema::create('professional_service', function (Blueprint $table) {
            $table->foreignId('tenant_id');
            $table->foreignId('professional_id');
            $table->foreignId('service_id');

            $table->primary(['professional_id', 'service_id']);
            $table->foreign(['tenant_id', 'professional_id'])
                ->references(['tenant_id', 'id'])->on('professionals')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'service_id'])
                ->references(['tenant_id', 'id'])->on('services')->cascadeOnDelete();
            $table->index(['service_id', 'tenant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('professional_service');

        foreach (['professionals', 'services'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropUnique(['tenant_id', 'id']);
            });
        }
    }
};
