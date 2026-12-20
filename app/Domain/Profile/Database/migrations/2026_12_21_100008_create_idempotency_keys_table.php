<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('key', 100);
            $t->char('fingerprint', 64); // sha256(method|path|body)
            $t->unsignedSmallInteger('response_status')->nullable(); // null = in flight
            $t->jsonb('response_body')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('created_at')->nullable();

            $t->unique(['user_id', 'key']);
            $t->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
