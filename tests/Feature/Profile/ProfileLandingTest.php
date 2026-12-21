<?php

namespace Tests\Feature\Profile;

use Tests\TestCase;

/** profile host: "/" is the Profile Builder landing, the owner resume lives at /bekzod. */
class ProfileLandingTest extends TestCase
{
    public function test_profile_host_root_is_the_landing_page(): void
    {
        $r = $this->get('https://profile.nextgenbeing.com/');
        $r->assertOk();
        $r->assertSee('rel="canonical" href="https://profile.nextgenbeing.com/"', false);
        $r->assertSee('profile.nextgenbeing.com/', false);
        $r->assertSee('href="'.url('/bekzod').'"', false);
        $r->assertDontSee('Senior Backend Engineer');
        $r->assertDontSee('cdn.', false);
        $r->assertDontSee('googleapis', false);
        $r->assertSee('Tez orada: Android, iOS va veb');
    }

    public function test_owner_resume_moved_to_bekzod_with_matching_canonical(): void
    {
        $r = $this->get('https://profile.nextgenbeing.com/bekzod');
        $r->assertOk();
        $r->assertSee('rel="canonical" href="https://profile.nextgenbeing.com/bekzod"', false);
        $r->assertSee('property="og:url" content="https://profile.nextgenbeing.com/bekzod"', false);
        $r->assertSee('https://profile.nextgenbeing.com/uploads/bekzod-og.png', false);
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
