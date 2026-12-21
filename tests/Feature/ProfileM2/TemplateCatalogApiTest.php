<?php

namespace Tests\Feature\ProfileM2;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

/** GET /config template list and the slugs the template renderer's public paths need. */
class TemplateCatalogApiTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
    }

    public function test_config_lists_selectable_templates_only(): void
    {
        config(['profile.templates' => ['plain' => ['status' => 'active'], 'it-min' => ['status' => 'beta'], 'old' => ['status' => 'hidden']]]);
        $r = $this->api('GET', '/config')->assertOk();
        $this->assertSame(['plain', 'it-min'], array_column($r->json('templates'), 'id'));
        $this->assertNull($r->json('templates.0.preview_url'));
        $this->assertSame(12, strlen($r->json('templates_version')));
    }

    public function test_renderer_paths_are_reserved_slugs(): void
    {
        $h = $this->bearer(User::factory()->create(['created_at' => now()->subDays(3)]));
        foreach (['credits', 'profile-static', 'uploads', 'photo', 'exports'] as $slug) {
            $this->api('GET', "/slugs/check?slug=$slug", [], $h)->assertOk()->assertJson(['available' => false, 'reason' => 'reserved']);
        }
    }
}
