<?php

namespace Tests\Feature;

use App\Livewire\NewsletterSubscribe;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LivewireMalformedPayloadTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public static function malformedComponents(): array
    {
        $item = fn ($snapshot) => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]];

        return [
            'components is not a list' => ['x'],
            'component is not an array' => [['x']],
            'snapshot missing' => [[['updates' => [], 'calls' => []]]],
            'snapshot is not json' => [$item('not-json')],
            'snapshot is json null' => [$item('null')],
            'snapshot lacks keys' => [$item('{}')],
            'updates and calls missing' => [[['snapshot' => '{}']]],
        ];
    }

    #[DataProvider('malformedComponents')]
    public function test_malformed_payload_is_400(mixed $components): void
    {
        $this->withHeader('X-Livewire', 'true')
            ->postJson('/livewire/update', ['components' => $components])
            ->assertStatus(400);
    }

    public function test_real_payload_still_works(): void
    {
        Livewire::test(NewsletterSubscribe::class)
            ->set('email', 'reader@example.com')
            ->assertSet('email', 'reader@example.com');
    }
}
