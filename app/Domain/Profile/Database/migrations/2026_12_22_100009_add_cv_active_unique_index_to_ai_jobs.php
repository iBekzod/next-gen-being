<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // one CV in flight per profile, decided by the database (cv_busy), not by a check-then-write
        DB::statement("CREATE UNIQUE INDEX ai_jobs_cv_active_unique ON ai_jobs (profile_id) WHERE kind = 'cv' AND status IN ('queued','extracting','analyzing')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ai_jobs_cv_active_unique');
    }
};
