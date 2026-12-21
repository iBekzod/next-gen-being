<?php

namespace Tests\Unit\ProfileM2;

use App\Domain\Profile\Doc\InvalidProfileDoc;
use App\Domain\Profile\Doc\PatchEngine;
use App\Domain\Profile\Doc\ProfileDoc;
use PHPUnit\Framework\TestCase;

class PatchEngineTest extends TestCase
{
    private function apply(array $ops, ?array $doc = null, array $theme = [], ?string $lang = null)
    {
        return (new PatchEngine())->apply($doc ?? ProfileDoc::empty(), $theme, $lang, $ops);
    }

    private function bad(array $ops, ?array $doc = null): void
    {
        try {
            $this->apply($ops, $doc);
        } catch (InvalidProfileDoc) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('patch must be rejected: '.json_encode($ops));
    }

    public function test_empty_doc_has_every_section(): void
    {
        $d = ProfileDoc::empty();
        foreach (['name', 'role', 'bio', 'location', 'skills', 'experience', 'education', 'projects', 'languages', 'links', 'contacts'] as $k) {
            $this->assertArrayHasKey($k, $d);
        }
        $this->assertSame([null, null, null], array_values($d['contacts']));
    }

    public function test_set_scalar_added_then_modified_then_remove(): void
    {
        $r = $this->apply([['op' => 'set', 'section' => 'name', 'index' => null, 'value' => 'Ali Valiyev']]);
        $this->assertSame('Ali Valiyev', $r->doc['name']);
        $this->assertSame([['kind' => 'added', 'section' => 'name', 'detail' => 'Ali Valiyev']], $r->changes);
        $r2 = (new PatchEngine())->apply($r->doc, [], null, [['op' => 'set', 'section' => 'name', 'index' => null, 'value' => 'Ali V.']]);
        $this->assertSame('modified', $r2->changes[0]['kind']);
        $r3 = (new PatchEngine())->apply($r2->doc, [], null, [['op' => 'remove', 'section' => 'name', 'index' => null]]);
        $this->assertSame('', $r3->doc['name']);
        $this->assertSame('removed', $r3->changes[0]['kind']);
    }

    public function test_skills_add_remove_dedupe_and_index_set(): void
    {
        $r = $this->apply([
            ['op' => 'add', 'section' => 'skills', 'index' => null, 'value' => 'Docker'],
            ['op' => 'add', 'section' => 'skills', 'index' => null, 'value' => 'PHP'],
            ['op' => 'add', 'section' => 'skills', 'index' => null, 'value' => 'docker'], // duplicate: ignored
            ['op' => 'add', 'section' => 'skills', 'index' => 0, 'value' => 'Go'],
        ]);
        $this->assertSame(['Go', 'Docker', 'PHP'], $r->doc['skills']);
        $this->assertCount(3, $r->changes);
        $r2 = (new PatchEngine())->apply($r->doc, [], null, [['op' => 'remove', 'section' => 'skills', 'index' => 1], ['op' => 'set', 'section' => 'skills', 'index' => 0, 'value' => 'Rust']]);
        $this->assertSame(['Rust', 'PHP'], $r2->doc['skills']);
        $this->assertSame(['removed', 'modified'], array_column($r2->changes, 'kind'));
        $this->assertSame('Docker', $r2->changes[0]['detail']);
    }

    public function test_set_whole_list_without_index(): void
    {
        $r = $this->apply([['op' => 'set', 'section' => 'skills', 'index' => null, 'value' => ['A', 'B']]]);
        $this->assertSame(['A', 'B'], $r->doc['skills']);
    }

    public function test_experience_item_gets_a_server_uuid_and_clean_fields(): void
    {
        $r = $this->apply([['op' => 'add', 'section' => 'experience', 'index' => null, 'value' => ['company' => 'Acme', 'title' => 'Dev', 'from' => '2020-03', 'to' => 'present', 'text' => 'Built things', 'id' => 'evil']]]);
        $e = $r->doc['experience'][0];
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $e['id']);
        $this->assertNotSame('evil', $e['id']);
        $this->assertSame(['Acme', 'Dev', '2020-03', 'present'], [$e['company'], $e['title'], $e['from'], $e['to']]);
        $this->assertSame('Dev, Acme', $r->changes[0]['detail']);
    }

    public function test_html_is_stripped_not_stored(): void
    {
        $r = $this->apply([['op' => 'set', 'section' => 'bio', 'index' => null, 'value' => "Hello <script>alert(1)</script><b>world</b> <img src=x onerror=y>\x07"]]);
        $this->assertStringNotContainsString('<', $r->doc['bio']);
        $this->assertStringNotContainsString('>', $r->doc['bio']);
        $this->assertStringNotContainsString("\x07", $r->doc['bio']);
        $this->assertStringContainsString('world', $r->doc['bio']);
    }

    public function test_unsafe_urls_are_rejected(): void
    {
        foreach (['javascript:alert(1)', 'data:text/html,x', 'http://plain.example', 'ftp://x', '//evil.example', ' JaVaScRiPt:alert(1)'] as $u) {
            $this->bad([['op' => 'add', 'section' => 'links', 'index' => null, 'value' => ['label' => 'x', 'url' => $u]]]);
        }
        foreach (['https://example.com/a', 'mailto:a@b.uz', 'tel:+998901234567'] as $u) {
            $r = $this->apply([['op' => 'add', 'section' => 'links', 'index' => null, 'value' => ['label' => 'x', 'url' => $u]]]);
            $this->assertSame($u, $r->doc['links'][0]['url']);
        }
        $this->bad([['op' => 'add', 'section' => 'projects', 'index' => null, 'value' => ['name' => 'P', 'url' => 'javascript:1']]]);
    }

    public function test_limits_41st_skill_and_length_overflow_rejected(): void
    {
        $doc = ProfileDoc::empty();
        $doc['skills'] = array_map(fn ($i) => "s$i", range(1, 40));
        $this->bad([['op' => 'add', 'section' => 'skills', 'index' => null, 'value' => 'one more']], $doc);
        $this->bad([['op' => 'set', 'section' => 'name', 'index' => null, 'value' => str_repeat('a', 81)]]);
        $this->bad([['op' => 'set', 'section' => 'bio', 'index' => null, 'value' => str_repeat('a', 1201)]]);
        $this->bad([['op' => 'add', 'section' => 'skills', 'index' => null, 'value' => str_repeat('a', 41)]]);
        $this->bad([['op' => 'add', 'section' => 'experience', 'index' => null, 'value' => ['company' => 'A', 'title' => 'B', 'text' => str_repeat('x', 601)]]]);
    }

    public function test_bad_ops_sections_and_indexes_are_rejected(): void
    {
        $this->bad([['op' => 'drop', 'section' => 'name', 'index' => null, 'value' => 'x']]);
        $this->bad([['op' => 'set', 'section' => 'contacts', 'index' => null, 'value' => 'x']]);        // not patchable by AI
        $this->bad([['op' => 'set', 'section' => 'data_json.__proto__', 'index' => null, 'value' => 'x']]);
        $this->bad([['op' => 'set', 'section' => 'password', 'index' => null, 'value' => 'x']]);
        $this->bad([['op' => 'remove', 'section' => 'skills', 'index' => 0]]);                           // empty list
        $this->bad([['op' => 'remove', 'section' => 'skills', 'index' => -1]]);
        $this->bad([['op' => 'add', 'section' => 'skills', 'index' => 5, 'value' => 'X']]);              // past the end
        $this->bad([['op' => 'set', 'section' => 'skills', 'index' => 0, 'value' => 'X']]);              // nothing at 0
        $this->bad([['op' => 'set', 'section' => 'name', 'index' => null, 'value' => ['a']]]);
        $this->bad([['op' => 'set', 'section' => 'name', 'index' => null]]);
        $this->bad([['op' => 'set', 'section' => 'name', 'index' => 2, 'value' => 'x']]);                // index on scalar
        $this->bad([['op' => 'add', 'section' => 'name', 'index' => null, 'value' => 'x']]);             // add on scalar
        $this->bad([['op' => 'add', 'section' => 'experience', 'index' => null, 'value' => ['company' => '', 'title' => '']]]);
        $this->bad([['op' => 'add', 'section' => 'experience', 'index' => null, 'value' => ['company' => 'A', 'from' => '03/2020']]]);
        $this->bad([['op' => 'set', 'section' => 'language', 'index' => null, 'value' => 'klingon']]);
        $this->bad([['op' => 'set', 'section' => 'design', 'index' => null, 'value' => ['tone' => 'neon']]]);
        $this->bad([['op' => 'set', 'section' => 'design', 'index' => null, 'value' => ['accent' => 'red']]]);
    }

    public function test_design_and_language_ops_change_theme_and_profile_lang(): void
    {
        $r = $this->apply([
            ['op' => 'set', 'section' => 'design', 'index' => null, 'value' => ['tone' => 'darker', 'accent' => '#12ab34']],
            ['op' => 'set', 'section' => 'language', 'index' => null, 'value' => 'ru'],
        ]);
        $this->assertSame(['tone' => 'darker', 'accent' => '#12ab34', 'template' => null, 'privacy' => ['contact_visibility' => 'hidden', 'index_allowed' => false]], $r->theme);
        $this->assertSame('ru', $r->lang);
        $this->assertSame(['design', 'language'], array_column($r->changes, 'section'));
    }

    public function test_patch_is_all_or_nothing_and_does_not_mutate_the_input(): void
    {
        $doc = ProfileDoc::empty();
        try {
            $this->apply([
                ['op' => 'set', 'section' => 'name', 'index' => null, 'value' => 'Good'],
                ['op' => 'set', 'section' => 'bio', 'index' => null, 'value' => str_repeat('x', 5000)],
            ], $doc);
            $this->fail();
        } catch (InvalidProfileDoc) {
        }
        $this->assertSame('', $doc['name']);
    }

    public function test_no_ops_means_no_changes_and_unchanged_doc(): void
    {
        $r = $this->apply([]);
        $this->assertSame([], $r->changes);
        $this->assertFalse($r->changed());
        $r2 = $this->apply([['op' => 'set', 'section' => 'name', 'index' => null, 'value' => '']]); // no-op on empty
        $this->assertFalse($r2->changed());
    }

    public function test_detail_is_capped_at_80_chars(): void
    {
        $r = $this->apply([['op' => 'set', 'section' => 'bio', 'index' => null, 'value' => str_repeat('é', 300)]]);
        $this->assertLessThanOrEqual(80, mb_strlen($r->changes[0]['detail']));
    }

    public function test_nfc_normalisation(): void
    {
        $r = $this->apply([['op' => 'set', 'section' => 'name', 'index' => null, 'value' => "Jose\u{0301}"]]);
        $this->assertSame("Jos\u{00e9}", $r->doc['name']);
    }

    public function test_uzbek_apostrophes_and_cyrillic_survive(): void
    {
        $r = $this->apply([['op' => 'set', 'section' => 'bio', 'index' => null, 'value' => "O'zbek, G‘ayrat, қўшиқ ҳамда ғоя"]]);
        $this->assertSame("O'zbek, G‘ayrat, қўшиқ ҳамда ғоя", $r->doc['bio']);
    }
}
