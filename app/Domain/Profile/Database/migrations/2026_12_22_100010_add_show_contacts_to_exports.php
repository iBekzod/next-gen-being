<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exports', function (Blueprint $t) {
            $t->boolean('show_contacts')->default(false)->after('lang');
        });
    }

    public function down(): void
    {
        Schema::table('exports', fn (Blueprint $t) => $t->dropColumn('show_contacts'));
    }
};
