<?php

namespace Tests\Feature\Profile;

use App\Support\FoliaLocale;
use Tests\TestCase;

/** Folia landing: language detection, CTA flag, localized head. */
class ProfileLandingLangTest extends TestCase
{
    private const URL = 'https://portfolio.nextgenbeing.com/';

    private function landing(array $headers = [], string $qs = '', array $cookies = [])
    {
        return $this->withHeaders(array_merge(['Accept-Language' => ''], $headers))->withCookies($cookies)->get(self::URL.$qs);
    }

    public function test_default_is_uz_without_signals(): void
    {
        $this->landing()->assertOk()->assertSee('<html lang="uz">', false)->assertSee('CV’ing hali', false);
    }

    public function test_country_header_picks_language(): void
    {
        foreach (['UZ' => 'uz', 'RU' => 'ru', 'KZ' => 'ru', 'BY' => 'ru', 'GE' => 'ru', 'US' => 'en', 'DE' => 'en'] as $c => $l) {
            $this->landing(['CF-IPCountry' => $c])->assertSee('<html lang="'.$l.'">', false);
        }
    }

    public function test_query_beats_cookie_beats_country_beats_accept_language(): void
    {
        $h = ['CF-IPCountry' => 'RU', 'Accept-Language' => 'en'];
        $this->landing($h)->assertSee('<html lang="ru">', false);
        $this->landing($h, '', [FoliaLocale::COOKIE => 'uz'])->assertSee('<html lang="uz">', false);
        $this->landing($h, '?lang=en', [FoliaLocale::COOKIE => 'uz'])->assertSee('<html lang="en">', false);
    }

    public function test_accept_language_used_when_country_unknown(): void
    {
        $this->landing(['CF-IPCountry' => 'XX', 'Accept-Language' => 'ru-RU,ru;q=0.9,en;q=0.8'])->assertSee('<html lang="ru">', false);
        $this->landing(['Accept-Language' => 'fr,en;q=0.5'])->assertSee('<html lang="en">', false);
        $this->landing(['Accept-Language' => 'de'])->assertSee('<html lang="uz">', false);
    }

    public function test_invalid_lang_param_is_ignored_and_sets_no_cookie(): void
    {
        $r = $this->landing(['CF-IPCountry' => 'RU'], '?lang=xx');
        $r->assertSee('<html lang="ru">', false);
        $r->assertCookieMissing(FoliaLocale::COOKIE);
    }

    public function test_explicit_lang_sets_cookie_but_auto_detection_does_not(): void
    {
        $this->landing(['CF-IPCountry' => 'RU'])->assertCookieMissing(FoliaLocale::COOKIE);
        $this->landing([], '?lang=ru')->assertCookie(FoliaLocale::COOKIE, 'ru');
    }

    public function test_head_is_localized_per_language(): void
    {
        $ru = $this->landing([], '?lang=ru');
        $ru->assertSee('<title>Folia: загрузи резюме', false);
        $ru->assertSee('"inLanguage":"ru"', false);
        $ru->assertSee('property="og:locale" content="ru_RU"', false);
        $ru->assertSee('rel="canonical" href="https://portfolio.nextgenbeing.com/?lang=ru"', false);
        foreach (['uz', 'ru', 'en'] as $l) {
            $ru->assertSee('hreflang="'.$l.'" href="https://portfolio.nextgenbeing.com/?lang='.$l.'"', false);
        }
        $ru->assertSee('hreflang="x-default" href="https://portfolio.nextgenbeing.com/"', false);
        $ru->assertHeader('Content-Language', 'ru');

        $en = $this->landing([], '?lang=en');
        $en->assertSee('<title>Folia: upload your CV', false);
        $en->assertSee('"inLanguage":"en"', false);
        $en->assertSee('portfolio.nextgenbeing.com/<b>your-name</b>', false);
    }

    public function test_cta_hidden_when_app_not_live(): void
    {
        config(['folia.app_live' => false]);
        foreach (['uz', 'ru', 'en'] as $l) {
            $r = $this->landing([], '?lang='.$l);
            $r->assertDontSee('data-cta=', false);
            $r->assertDontSee('/app/', false);
        }
    }

    public function test_cta_links_to_app_with_language_when_live(): void
    {
        config(['folia.app_live' => true]);
        foreach (['uz' => 'Boshlash', 'ru' => 'Начать', 'en' => 'Get started'] as $l => $label) {
            $r = $this->landing([], '?lang='.$l);
            $r->assertSee($label);
            $r->assertSee('href="'.url('/app/').'/?lang='.$l.'"', false);
        }
    }

    public function test_no_soon_marker_for_web_and_translation_keys_match(): void
    {
        foreach (['uz', 'ru', 'en'] as $l) {
            $this->landing([], '?lang='.$l)->assertDontSee('Tez orada')->assertDontSee('скоро')->assertDontSee('Coming soon');
        }
        $keys = array_keys(require lang_path('uz/folia.php'));
        foreach (['ru', 'en'] as $l) {
            $this->assertSame($keys, array_keys(require lang_path($l.'/folia.php')), $l);
        }
    }

    public function test_vary_and_cache_headers(): void
    {
        $r = $this->landing();
        $r->assertHeader('Cache-Control');
        $this->assertStringContainsString('private', $r->headers->get('Cache-Control'));
        $this->assertStringContainsString('CF-IPCountry', $r->headers->get('Vary'));
    }
}
