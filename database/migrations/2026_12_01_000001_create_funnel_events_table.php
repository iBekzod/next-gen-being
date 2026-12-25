<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email gate requests and checkout starts. Neither was stored anywhere:
 * `pending_prompt_listing` is removed after verification and checkout is a
 * redirect to Lemon Squeezy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funnel_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->string('subject', 191)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('funnel_events');
    }
};
