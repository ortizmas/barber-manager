<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->boolean('is_enabled')->default(false);
            $table->integer('points_per_transaction');
            $table->integer('reward_points');
            $table->string('reward_name', 120);
            $table->timestamps();
        });

        Schema::create('loyalty_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id');
            $table->foreignId('financial_entry_id')->nullable()->unique();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('request_id')->nullable();
            $table->integer('points');
            $table->string('reward_name', 120)->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'financial_entry_id'])->references(['tenant_id', 'id'])->on('financial_entries')->restrictOnDelete();
            $table->unique(['tenant_id', 'request_id']);
            $table->index(['tenant_id', 'customer_id', 'id']);
            $table->index(['tenant_id', 'created_at', 'id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE loyalty_programs
                ADD CONSTRAINT loyalty_programs_points_check CHECK (points_per_transaction > 0 AND reward_points > 0),
                ADD CONSTRAINT loyalty_programs_reward_check CHECK (btrim(reward_name) <> '');
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE loyalty_movements
                ADD CONSTRAINT loyalty_movements_source_check CHECK (
                    (points > 0 AND financial_entry_id IS NOT NULL AND request_id IS NULL AND reward_name IS NULL)
                    OR (points < 0 AND financial_entry_id IS NULL AND request_id IS NOT NULL
                        AND reward_name IS NOT NULL AND btrim(reward_name) <> '')
                );
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_movements');
        Schema::dropIfExists('loyalty_programs');
    }
};
