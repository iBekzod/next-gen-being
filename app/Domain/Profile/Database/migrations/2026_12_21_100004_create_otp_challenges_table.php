<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('otp_challenges', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('channel', 8); // email|phone
            $t->char('target_hash', 64)->index(); // HMAC of normalized target; raw target is never stored
            $t->char('code_hash', 64);
            $t->string('purpose', 8)->default('login'); // login|link
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // set for purpose=link
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->unsignedSmallInteger('max_attempts')->default(3);
            $t->timestamp('expires_at');
            $t->timestamp('consumed_at')->nullable();
            $t->timestamp('created_at')->nullable();

            $t->index(['target_hash', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_challenges');
    }
};
