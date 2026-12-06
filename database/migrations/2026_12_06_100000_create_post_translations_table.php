<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('title');
            $table->text('excerpt')->nullable();
            $table->longText('content');
            $table->string('meta_title')->nullable();
            $table->text('meta_description')->nullable();
            // draft = translated, not yet verified; published = verified and live;
            // stale = the English source changed after this was translated.
            $table->string('status', 16)->default('draft');
            $table->string('source_hash', 40)->nullable();   // sha1(title|excerpt|content) of the English post
            $table->string('translated_by', 64)->nullable(); // model / pipeline
            $table->json('review')->nullable();               // verifier output (numbers, links, verdict)
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['post_id', 'locale']);
            $table->index(['locale', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_translations');
    }
};
