<?php

namespace Tests\Feature\Newsletter;

use App\Models\NewsletterSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ResubscribeTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_subscribe_mavjud_sozlamalarni_ochirmaydi(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $subscription = NewsletterSubscription::create([
            'email' => 'eski@example.org',
            'user_id' => $user->id,
            'frequency' => 'daily',
            'preferences' => ['pending_prompt_listing' => 'fittrack-workout-saas'],
            'is_active' => false,
        ]);

        $this->postJson(route('newsletter.quick-subscribe'), ['email' => 'eski@example.org'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $fresh = $subscription->fresh();

        $this->assertSame('daily', $fresh->frequency);
        $this->assertSame($user->id, (int) $fresh->user_id);
        $this->assertSame(
            'fittrack-workout-saas',
            data_get($fresh->preferences, 'pending_prompt_listing')
        );
        $this->assertTrue($fresh->is_active);
        $this->assertSame(1, NewsletterSubscription::count());
    }

    public function test_quick_subscribe_yangi_obunachiga_haftalik_beradi(): void
    {
        Mail::fake();

        $this->postJson(route('newsletter.quick-subscribe'), ['email' => 'yangi@example.org'])
            ->assertOk();

        $subscription = NewsletterSubscription::where('email', 'yangi@example.org')->firstOrFail();

        $this->assertSame('weekly', $subscription->frequency);
        $this->assertNull($subscription->preferences);
        $this->assertTrue($subscription->is_active);
    }
}
