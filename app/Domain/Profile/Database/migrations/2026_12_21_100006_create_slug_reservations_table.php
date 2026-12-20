<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('slug_reservations', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 40)->unique();
            $t->string('reason', 24); // owner|admin|deleted_hold|redirect
            $t->timestamp('until')->nullable(); // null = permanent
            $t->foreignId('holder_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('profile_id')->nullable(); // redirect target
            $t->timestamps();

            $t->index('until');
        });

        // The owner's own page. Claimable only by a user with the verified owner email
        // (see SlugPolicy); nobody else can take it, nor can it expire.
        DB::table('slug_reservations')->insert([
            'slug' => 'bekzoderkinov',
            'reason' => 'owner',
            'until' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('slug_reservations');
    }
};
