<?php

namespace Tests\Feature\Newsletter;

use App\Livewire\NewsletterSubscribe;
use App\Models\NewsletterSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SourceTest extends TestCase
{
    use RefreshDatabase;

    private function submit(string $email, string $source): ?string
    {
        Livewire::test(NewsletterSubscribe::class, ['source' => $source])
            ->set('email', $email)
            ->call('subscribe');

        return NewsletterSubscription::where('email', $email)->firstOrFail()->source;
    }

    public function test_first_form_is_kept(): void
    {
        $this->assertSame('footer', $this->submit('reader@example.org', 'footer'));
        $this->assertSame('footer', $this->submit('reader@example.org', 'exit'));
    }

    public function test_unknown_source_is_not_stored(): void
    {
        $this->assertNull($this->submit('other@example.org', 'anything'));
    }

    public function test_json_endpoints_are_labelled(): void
    {
        $this->postJson(route('newsletter.subscribe'), ['email' => 'api@example.org']);
        $this->postJson(route('newsletter.quick-subscribe'), ['email' => 'quick@example.org']);

        $this->assertDatabaseHas('newsletter_subscriptions', ['email' => 'api@example.org', 'source' => 'api']);
        $this->assertDatabaseHas('newsletter_subscriptions', ['email' => 'quick@example.org', 'source' => 'quick']);
    }
}
