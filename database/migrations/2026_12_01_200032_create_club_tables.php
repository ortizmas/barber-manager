<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('club_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id');
            $table->string('name');
            $table->string('description', 500)->nullable();
            $table->decimal('price', 12, 2);
            $table->integer('visit_limit');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign(['tenant_id', 'service_id'])->references(['tenant_id', 'id'])->on('services')->restrictOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('club_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('club_plan_id');
            $table->foreignId('customer_id');
            $table->foreignId('service_id');
            $table->foreignId('financial_entry_id')->unique();
            $table->uuid('request_id');
            $table->string('plan_name');
            $table->integer('visit_limit');
            $table->date('starts_on');
            $table->date('expires_on');
            $table->timestamps();

            $table->foreign(['tenant_id', 'club_plan_id'])->references(['tenant_id', 'id'])->on('club_plans')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'service_id'])->references(['tenant_id', 'id'])->on('services')->restrictOnDelete();
            $table->foreign(['tenant_id', 'financial_entry_id'])->references(['tenant_id', 'id'])->on('financial_entries')->restrictOnDelete();
            $table->unique(['tenant_id', 'request_id']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'customer_id', 'expires_on']);
        });

        Schema::create('club_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('club_cycle_id');
            $table->foreignId('appointment_id')->unique();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->foreign(['tenant_id', 'club_cycle_id'])->references(['tenant_id', 'id'])->on('club_cycles')->restrictOnDelete();
            $table->foreign(['tenant_id', 'appointment_id'])->references(['tenant_id', 'id'])->on('appointments')->restrictOnDelete();
            $table->index(['tenant_id', 'club_cycle_id']);
        });

        DB::statement('ALTER TABLE club_plans ADD CONSTRAINT club_plans_values_check CHECK (price > 0 AND price < 10000000000 AND visit_limit > 0)');
        DB::statement('ALTER TABLE club_cycles ADD CONSTRAINT club_cycles_dates_check CHECK (starts_on < expires_on AND visit_limit > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('club_visits');
        Schema::dropIfExists('club_cycles');
        Schema::dropIfExists('club_plans');
    }
};
