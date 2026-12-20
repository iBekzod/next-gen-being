<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('slug', 40)->unique(); // lowercase only (enforced by SlugPolicy); soft-deleted rows keep the slug
            $t->string('status', 12)->default('draft'); // draft|published|suspended
            $t->string('template', 40)->nullable();
            $t->jsonb('theme_json')->nullable();
            $t->jsonb('data_json')->nullable();
            $t->unsignedSmallInteger('schema_version')->default(1);
            $t->jsonb('section_order')->nullable();
            $t->jsonb('section_hidden')->nullable();
            $t->boolean('index_allowed')->default(false);
            $t->string('contact_visibility', 12)->default('hidden');
            $t->boolean('is_paid')->default(false);
            $t->timestamp('published_at')->nullable();
            $t->timestamp('slug_changed_at')->nullable();
            $t->timestamps();
            $t->softDeletes();

            $t->index(['user_id', 'deleted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
