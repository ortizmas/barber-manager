<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_reactivations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->foreignId('reactivated_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('reactivated_at');
            $table->string('reason');
            $table->date('previous_canceled_on');
            $table->timestamp('previous_canceled_at');
            $table->foreignId('previous_canceled_by')->constrained('users')->restrictOnDelete();
            $table->string('previous_cancel_reason');
            $table->index(['subscription_id', 'reactivated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_reactivations');
    }
};
