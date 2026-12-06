<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->unsignedSmallInteger('public_booking_confirmation_minutes')->nullable();
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->timestamp('public_booking_confirmation_due_at')->nullable();
        });

        DB::statement('ALTER TABLE tenants ADD CONSTRAINT tenants_confirmation_minutes_range CHECK (public_booking_confirmation_minutes BETWEEN 1 AND 10080)');
        DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_confirmation_due_before_start CHECK (public_booking_confirmation_due_at < starts_at)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE appointments DROP CONSTRAINT appointments_confirmation_due_before_start');
        DB::statement('ALTER TABLE tenants DROP CONSTRAINT tenants_confirmation_minutes_range');
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn('public_booking_confirmation_due_at'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('public_booking_confirmation_minutes'));
    }
};
