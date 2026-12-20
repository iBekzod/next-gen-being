<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->uuid('family_id')->index();
            $t->char('token_hash', 64)->unique();
            $t->string('device_name', 120)->nullable();
            $t->string('platform', 16)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('rotated_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoked_reason', 32)->nullable();
            $t->unsignedBigInteger('replaced_by_id')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('created_at')->nullable();

            $t->index(['user_id', 'revoked_at']);
            $t->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refresh_tokens');
    }
};
