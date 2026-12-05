<?php

namespace Tests\Feature\Newsletter;

use App\Livewire\NewsletterSubscribe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class MailFailureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::shouldReceive('send')->andThrow(new \Exception('smtp down'));
    }

    public function test_livewire_form_shows_an_error(): void
    {
        Livewire::test(NewsletterSubscribe::class)
            ->set('email', 'reader@example.org')
            ->call('subscribe')
            ->assertSet('subscribed', false)
            ->assertSee('We could not send the confirmation email');
    }

    public function test_json_endpoints_report_the_failure(): void
    {
        $this->postJson(route('newsletter.quick-subscribe'), ['email' => 'quick@example.org'])
            ->assertStatus(503)
            ->assertJson(['ok' => false]);

        $this->postJson(route('newsletter.subscribe'), ['email' => 'api@example.org'])
            ->assertStatus(503)
            ->assertJson(['success' => false]);
    }
}
