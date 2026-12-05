<?php

namespace Tests\Feature\Newsletter;

use App\Services\NewsletterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResubscribeTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeat_submit_keeps_a_verified_subscribers_choices(): void
    {
        $service = app(NewsletterService::class);
        $first = $service->subscribe('reader@example.org', null, 'daily', ['topics' => ['devops']]);
        $service->verify($first->token);

        $again = $service->subscribe('reader@example.org')->fresh();

        $this->assertSame('daily', $again->frequency);
        $this->assertSame(['topics' => ['devops']], $again->preferences);
        $this->assertNotNull($again->verified_at);
    }

    public function test_unsubscribed_address_is_reactivated_only_by_confirmation(): void
    {
        $service = app(NewsletterService::class);
        $first = $service->subscribe('gone@example.org');
        $service->verify($first->token);
        $first->fresh()->unsubscribe();

        $again = $service->subscribe('gone@example.org')->fresh();

        $this->assertFalse($again->is_active);
        $this->assertNull($again->verified_at);

        $service->verify($again->token);

        $this->assertTrue($again->fresh()->is_active);
    }
}
