<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('quota_reservations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('period', 7);                        // value at reservation time: a refund goes to THIS month/day
            $t->date('day');
            $t->string('scope', 8);                         // chat|files
            $t->string('status', 10)->default('reserved');  // reserved|committed|released
            $t->uuid('ai_job_id')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('created_at')->nullable();

            $t->index(['status', 'expires_at']);
            $t->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quota_reservations');
    }
};
