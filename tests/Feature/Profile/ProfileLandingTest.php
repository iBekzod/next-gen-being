<?php

namespace Tests\Feature\Profile;

use Tests\TestCase;

/** profile host: "/" is the Profile Builder landing, the owner resume lives at /bekzod. */
class ProfileLandingTest extends TestCase
{
    public function test_profile_host_root_is_the_landing_page(): void
    {
        $r = $this->withHeaders(['Accept-Language' => ''])->get('https://portfolio.nextgenbeing.com/');
        $r->assertOk();
        $r->assertSee('rel="canonical" href="https://portfolio.nextgenbeing.com/?lang=uz"', false);
        $r->assertSee('portfolio.nextgenbeing.com/', false);
        $r->assertSee('href="'.url('/bekzod').'"', false);
        $r->assertDontSee('Senior Backend Engineer');
        $r->assertDontSee('cdn.', false);
        $r->assertDontSee('googleapis', false);
        $r->assertDontSee('Tez orada');
    }

    public function test_owner_resume_moved_to_bekzod_with_matching_canonical(): void
    {
        $r = $this->get('https://portfolio.nextgenbeing.com/bekzod');
        $r->assertOk();
        $r->assertSee('rel="canonical" href="https://portfolio.nextgenbeing.com/bekzod"', false);
        $r->assertSee('property="og:url" content="https://portfolio.nextgenbeing.com/bekzod"', false);
        $r->assertSee('https://portfolio.nextgenbeing.com/uploads/bekzod-og.png', false);
    }

    public function test_landing_assets_exist_and_are_small(): void
    {
        foreach (['promo.mp4' => 3_000_000, 'poster.webp' => 200_000, 'frame-01-hook.webp' => 200_000, 'frame-03-slug.webp' => 200_000, 'frame-04-havola.webp' => 200_000, 'og.jpg' => 200_000] as $f => $max) {
            $p = public_path('profile-landing/'.$f);
            $this->assertFileExists($p);
            $this->assertLessThanOrEqual($max, filesize($p), $f);
        }
    }
}
