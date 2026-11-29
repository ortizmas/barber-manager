<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->foreignId('professional_id')->nullable();
            $table->foreignId('branch_id')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('reason')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign(['tenant_id', 'professional_id'])
                ->references(['tenant_id', 'id'])->on('professionals')->restrictOnDelete();
            $table->foreign(['tenant_id', 'branch_id'])
                ->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $table->index(['tenant_id', 'professional_id']);
            $table->index(['tenant_id', 'branch_id']);
            $table->index(['tenant_id', 'is_active', 'starts_at']);
        });

        DB::statement('ALTER TABLE schedule_blocks ADD CONSTRAINT schedule_blocks_target_check CHECK (professional_id IS NOT NULL OR branch_id IS NOT NULL)');
        DB::statement('ALTER TABLE schedule_blocks ADD CONSTRAINT schedule_blocks_interval_check CHECK (starts_at < ends_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_blocks');
    }
};
