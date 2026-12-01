<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->jsonb('disabled_features')->default('[]');
            $table->integer('max_branches')->nullable();
            $table->integer('max_professionals')->nullable();
            $table->integer('max_users')->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE plans
              ADD CONSTRAINT plans_access_rules_check CHECK (
                jsonb_typeof(disabled_features) = 'array'
                AND '["public_booking", "financial_reports", "inventory", "loyalty"]'::jsonb @> disabled_features
                AND (max_branches IS NULL OR max_branches >= 0)
                AND (max_professionals IS NULL OR max_professionals >= 0)
                AND (max_users IS NULL OR max_users >= 0)
              )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE plans DROP CONSTRAINT plans_access_rules_check');

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['disabled_features', 'max_branches', 'max_professionals', 'max_users']);
        });
    }
};
