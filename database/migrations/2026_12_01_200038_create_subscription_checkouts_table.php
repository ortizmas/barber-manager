<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_checkouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('reference')->unique();
            $table->string('gateway_session_id')->nullable()->unique();
            $table->string('status', 10);
            $table->integer('amount_minor');
            $table->string('currency', 3);
            $table->boolean('live_mode');
            $table->text('checkout_url')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'subscription_id'], 'subscription_checkouts_subscription_foreign')
                ->references(['tenant_id', 'id'])->on('subscriptions')->restrictOnDelete();
            $table->index(['tenant_id', 'subscription_id', 'id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE subscription_checkouts
                ADD CONSTRAINT subscription_checkouts_terms_check CHECK (currency = 'BRL' AND amount_minor BETWEEN 50 AND 99999999),
                ADD CONSTRAINT subscription_checkouts_state_check CHECK (
                    (status = 'creating' AND gateway_session_id IS NULL AND expires_at IS NULL)
                    OR (status IN ('open', 'processing', 'paid', 'expired') AND gateway_session_id IS NOT NULL AND expires_at IS NOT NULL)
                ),
                ADD CONSTRAINT subscription_checkouts_confirmed_check CHECK ((status = 'paid') = (confirmed_at IS NOT NULL)),
                ADD CONSTRAINT subscription_checkouts_link_check CHECK ((status = 'open') = (checkout_url IS NOT NULL));
            SQL);
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX subscription_checkouts_one_payable
            ON subscription_checkouts (subscription_id) WHERE status <> 'expired'
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_checkouts');
    }
};
