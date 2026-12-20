<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_identities', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('provider', 16); // google|apple|email|phone
            $t->string('subject'); // google/apple `sub`; email = lowercase address; phone = HMAC of E.164
            $t->string('email')->nullable();
            $t->boolean('email_verified')->default(false);
            $t->string('label')->nullable(); // masked display value (never raw phone)
            $t->text('apple_refresh_token')->nullable(); // encrypted, for revoke on deletion
            $t->timestamp('last_login_at')->nullable();
            $t->timestamps();

            $t->unique(['provider', 'subject']);
            $t->index('user_id');
            $t->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_identities');
    }
};
