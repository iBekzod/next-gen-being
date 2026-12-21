<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ai_jobs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('profile_id')->constrained('profiles')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 8);                          // chat|cv
            // active = queued|running|extracting|analyzing ; terminal = done|failed|canceled
            $t->string('status', 12);
            $t->string('stage', 24)->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();       // set on every terminal transition
            $t->string('model', 40)->nullable();
            $t->unsignedInteger('tokens_in')->default(0);
            $t->unsignedInteger('tokens_out')->default(0);
            $t->unsignedInteger('cache_read')->default(0);
            $t->unsignedBigInteger('cost_micro_usd')->nullable(); // null with the CLI provider (no per-call USD); the daily limit counts calls
            $t->string('error_code', 40)->nullable();
            $t->text('input_encrypted')->nullable();       // CV text only (Crypt), nulled on terminal state / after 24 h
            $t->uuid('message_id')->nullable();
            $t->uuid('result_message_id')->nullable();
            $t->timestamps();

            $t->index(['status', 'created_at']);
            $t->index('created_at');
            $t->index(['user_id', 'created_at']);
        });

        // chat_busy is decided by the database: at most ONE running chat job per profile (a single INSERT, no check-then-write race).
        DB::statement("CREATE UNIQUE INDEX ai_jobs_chat_running_unique ON ai_jobs (profile_id) WHERE kind = 'chat' AND status = 'running'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS ai_jobs_chat_running_unique');
        Schema::dropIfExists('ai_jobs');
    }
};
