<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('profile_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('locale', 8)->default('uz');
            $t->string('theme', 10)->default('system');
            $t->boolean('created_via_app')->default(false);
            $t->timestamp('deletion_requested_at')->nullable();
            $t->timestamp('purge_after')->nullable()->index();
            $t->timestamp('restored_at')->nullable();
            $t->timestamp('purged_at')->nullable();
            $t->string('apple_revoke_state', 16)->nullable(); // pending|done|skipped|failed
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_accounts');
    }
};
