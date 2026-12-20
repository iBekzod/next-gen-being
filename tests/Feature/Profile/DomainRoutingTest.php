<?php

namespace Tests\Feature\Profile;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\ProfileApiHelpers;
use Tests\TestCase;

/** The mobile API lives only on the profile host and must not disturb the main site or routes/api.php. */
class DomainRoutingTest extends TestCase
{
    use RefreshDatabase, ProfileApiHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProfile();
    }

    public function test_profile_api_is_not_served_from_the_main_domain(): void
    {
        foreach (['/api/v1/config', '/api/v1/auth/nonce', '/api/v1/me', '/api/v1/slugs/check'] as $path) {
            $r = $this->json('POST', 'https://nextgenbeing.com'.$path);
            $this->assertContains($r->status(), [404, 405, 401], $path);
            $this->assertStringNotContainsString('"upgrade_required"', $r->getContent());
        }
        $this->json('GET', 'https://nextgenbeing.com/api/v1/config')->assertNotFound();
    }

    public function test_existing_v1_api_still_answers_on_the_main_domain(): void
    {
        $this->json('GET', 'https://nextgenbeing.com/api/v1/categories')->assertOk();
    }

    public function test_existing_profile_host_root_route_is_untouched(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->getName() === 'bekzod.profile-host');
        $this->assertNotNull($route);
        $this->assertSame('profile.nextgenbeing.com', $route->getDomain());
        $this->assertSame('/', $route->uri());
    }

    public function test_public_slug_route_is_registered_after_the_main_routes(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes());
        $public = $routes->search(fn ($r) => $r->getName() === 'profile.public');
        $bekzod = $routes->search(fn ($r) => $r->getName() === 'bekzod');
        $this->assertNotFalse($public);
        $this->assertGreaterThan($bekzod, $public);
    }

    public function test_api_routes_are_domain_bound(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/') && str_contains($r->getActionName(), 'Domain\\Profile'));
        $this->assertGreaterThan(15, $routes->count());
        foreach ($routes as $r) {
            $this->assertSame('profile.nextgenbeing.com', $r->getDomain(), $r->uri());
        }
    }

    public function test_unknown_and_malformed_public_slugs_are_404_without_the_site_layout(): void
    {
        $r = $this->get('https://profile.nextgenbeing.com/nobody-here')->assertNotFound();
        $this->assertStringNotContainsString('<html', $r->getContent());
        $this->assertSame('noindex', $r->headers->get('X-Robots-Tag'));
        // too short to match the slug route: the site's generic 404 (needs the Vite manifest, absent in CI)
        $this->withoutVite();
        $this->get('https://profile.nextgenbeing.com/a')->assertNotFound();
    }
}
