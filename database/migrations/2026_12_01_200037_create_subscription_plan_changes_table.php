<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('subscription_plan_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_subscription_id');
            $table->foreignId('replacement_subscription_id')->unique();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('request_id')->unique();
            $table->string('timing', 9);
            $table->string('reason');
            $table->timestamps();

            $table->foreign(['tenant_id', 'source_subscription_id'], 'subscription_changes_source_foreign')
                ->references(['tenant_id', 'id'])->on('subscriptions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'replacement_subscription_id'], 'subscription_changes_replacement_foreign')
                ->references(['tenant_id', 'id'])->on('subscriptions')->restrictOnDelete();
            $table->index(['tenant_id', 'source_subscription_id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE subscription_plan_changes
                ADD CONSTRAINT subscription_changes_terms_check CHECK (
                    timing IN ('immediate', 'at_end') AND btrim(reason) <> ''
                    AND source_subscription_id <> replacement_subscription_id
                )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_plan_changes');
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
        });
    }
};
