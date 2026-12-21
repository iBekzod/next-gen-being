<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exports', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('profile_id')->constrained('profiles')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('format', 8);                        // pdf|pdf-ats
            $t->string('paper', 8);                         // a4|letter
            $t->string('lang', 8)->nullable();
            $t->unsignedInteger('profile_version');
            $t->string('status', 10)->default('queued');    // queued|rendering|ready|failed|expired
            $t->string('file_path', 500)->nullable();       // private disk
            $t->unsignedBigInteger('size')->nullable();
            $t->string('error_code', 40)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();

            $t->index(['profile_id', 'profile_version', 'format', 'paper', 'lang']);
            $t->index(['status', 'expires_at']);
        });
        DB::statement("ALTER TABLE exports ADD CONSTRAINT exports_status_check CHECK (status IN ('queued','rendering','ready','failed','expired'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
    }
};
