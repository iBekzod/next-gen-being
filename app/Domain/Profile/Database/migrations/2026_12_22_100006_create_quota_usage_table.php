<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('quota_usage', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('period', 7);                        // Asia/Tashkent calendar month, '2026-12'
            $t->unsignedInteger('chat_count')->default(0);
            $t->unsignedInteger('file_count')->default(0);
            $t->date('chat_day')->nullable();               // Asia/Tashkent day of chat_day_count
            $t->unsignedInteger('chat_day_count')->default(0);

            $t->unique(['user_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quota_usage');
    }
};
