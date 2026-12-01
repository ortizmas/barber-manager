<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->uuid('request_id')->unique();
            $table->string('plan_name');
            $table->string('billing_interval', 8);
            $table->decimal('price', 12, 2);
            $table->string('currency', 3);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('canceled_on')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->foreignId('canceled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'starts_on']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE subscriptions
                ADD CONSTRAINT subscriptions_terms_check CHECK (
                    starts_on < ends_on AND billing_interval IN ('monthly', 'annual')
                    AND price >= 0 AND price < 10000000000 AND currency ~ '^[A-Z]{3}$'
                ),
                ADD CONSTRAINT subscriptions_cancel_check CHECK (
                    (canceled_at IS NULL AND canceled_on IS NULL AND canceled_by IS NULL AND cancel_reason IS NULL)
                    OR (canceled_at IS NOT NULL AND canceled_on IS NOT NULL AND canceled_by IS NOT NULL
                        AND cancel_reason IS NOT NULL AND btrim(cancel_reason) <> '' AND canceled_on < ends_on)
                ),
                ADD CONSTRAINT subscriptions_no_overlap EXCLUDE USING gist (
                    numrange(tenant_id::numeric, tenant_id::numeric, '[]') WITH &&,
                    daterange(starts_on, GREATEST(starts_on, LEAST(ends_on, COALESCE(canceled_on, ends_on))), '[)') WITH &&
                )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
