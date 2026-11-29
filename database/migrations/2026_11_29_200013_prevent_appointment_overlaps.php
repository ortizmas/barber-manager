<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The singleton numeric range compares professional IDs without requiring btree_gist.
        DB::statement(<<<'SQL'
            ALTER TABLE appointments ADD CONSTRAINT appointments_professional_no_overlap
            EXCLUDE USING gist (
                numrange(professional_id::numeric, professional_id::numeric, '[]') WITH &&,
                tsrange(starts_at, ends_at, '[)') WITH &&
            )
            WHERE (status IN ('scheduled', 'confirmed', 'in_progress', 'completed'))
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE appointments DROP CONSTRAINT appointments_professional_no_overlap');
    }
};
