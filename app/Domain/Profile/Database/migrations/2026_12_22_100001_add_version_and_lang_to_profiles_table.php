<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $t) {
            $t->unsignedInteger('version')->default(0); // +1 on every successful patch (optimistic lock)
            $t->string('profile_lang', 8)->nullable();   // uz|uz-Cyrl|ru|en: language of the CONTENT
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $t) {
            $t->dropColumn(['version', 'profile_lang']);
        });
    }
};
