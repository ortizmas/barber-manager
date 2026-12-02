<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_checkouts', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('stripe_webhook_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_checkout_id');
            $table->string('event_id', 128);
            $table->string('event_type', 80);
            $table->boolean('live_mode');
            $table->timestamps();

            $table->foreign(['tenant_id', 'subscription_checkout_id'], 'stripe_webhook_receipts_checkout_foreign')
                ->references(['tenant_id', 'id'])->on('subscription_checkouts')->restrictOnDelete();
            $table->unique(['live_mode', 'event_id']);
            $table->index(['tenant_id', 'subscription_checkout_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_webhook_receipts');
        Schema::table('subscription_checkouts', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
        });
    }
};
