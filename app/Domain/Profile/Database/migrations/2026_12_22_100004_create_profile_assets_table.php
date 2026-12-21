<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('profile_assets', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignUuid('profile_id')->constrained('profiles')->cascadeOnDelete();
            $t->string('type', 8);                          // cv|avatar
            $t->string('original_name', 255)->nullable();
            $t->string('mime', 100)->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->char('sha256', 64)->nullable();
            $t->string('status', 12)->default('uploaded');  // uploaded|extracting|extracted|failed|deleted
            $t->unsignedSmallInteger('pages')->nullable();
            $t->unsignedInteger('chars')->nullable();
            $t->jsonb('pii_flags')->nullable();
            $t->string('storage_path', 500)->nullable();    // private disk only; extracted text is NEVER stored
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();

            $t->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_assets');
    }
};
