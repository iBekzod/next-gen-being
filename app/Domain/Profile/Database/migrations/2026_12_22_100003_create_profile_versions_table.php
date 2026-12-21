<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('profile_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('profile_id')->constrained('profiles')->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->unsignedSmallInteger('schema_version')->default(1);
            $t->jsonb('data_json')->nullable();
            $t->jsonb('theme_json')->nullable();
            $t->string('profile_lang', 8)->nullable();
            $t->string('reason', 12);                      // chat|cv|undo|restore|manual
            $t->uuid('message_id')->nullable();
            $t->timestamp('created_at')->nullable();

            $t->unique(['profile_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_versions');
    }
};
