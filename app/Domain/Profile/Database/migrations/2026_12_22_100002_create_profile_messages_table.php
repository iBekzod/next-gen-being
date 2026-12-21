<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('profile_messages', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('profile_id')->constrained('profiles')->cascadeOnDelete();
            $t->string('role', 10);                       // user|assistant
            $t->string('kind', 8)->default('text');       // text|file|system
            $t->string('status', 8)->default('done');     // pending|done|failed (GET lists done only)
            $t->text('content')->nullable();               // user text is stored MASKED (PII)
            $t->jsonb('file_meta')->nullable();            // name,size,type only; never file text
            $t->jsonb('patch_json')->nullable();
            $t->jsonb('changes_json')->nullable();
            $t->jsonb('suggestions_json')->nullable();
            $t->unsignedInteger('version_before')->nullable();
            $t->unsignedInteger('version_after')->nullable();
            $t->timestamp('undone_at')->nullable();
            $t->uuid('job_id')->nullable();
            $t->timestamp('created_at', 6)->nullable();    // microseconds: user/assistant pair keeps its order

            $t->index(['profile_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_messages');
    }
};
