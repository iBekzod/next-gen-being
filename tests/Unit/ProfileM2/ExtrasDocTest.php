<?php

namespace Tests\Unit\ProfileM2;

use App\Domain\Profile\Doc\InvalidProfileDoc;
use App\Domain\Profile\Doc\PatchEngine;
use App\Domain\Profile\Doc\ProfileDoc;
use App\Domain\Profile\Doc\ProfileDocKeys;
use App\Domain\Profile\Doc\ProfileDocValidator;
use Tests\TestCase;

class ExtrasDocTest extends TestCase
{
    private const ID1 = '11111111-1111-4111-8111-111111111111';

    private function ap(array $ops, ?array $doc = null, array $theme = [], bool $privileged = false, ?string $evidence = null, string $source = 'chat')
    {
        return (new PatchEngine())->apply($doc ?? ProfileDoc::empty(), $theme, 'uz', $ops, $privileged, $evidence, $source);
    }

    private function op(string $section, mixed $value = null, string $op = 'set', array $more = []): array
    {
        return ['op' => $op, 'section' => $section, 'index' => null] + ($value === null && $op === 'remove' ? [] : ['value' => $value]) + $more;
    }

    private function expectInvalid(callable $f): void
    {
        try {
            $f();
        } catch (InvalidProfileDoc) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('expected InvalidProfileDoc');
    }

    // ---- shape -------------------------------------------------------------------------------------------------

    public function test_empty_normalize_and_theme_shapes(): void
    {
        $e = ProfileDoc::empty();
        $this->assertSame(['common' => [], 'it' => [], 'chef' => []], $e['extras']);
        $this->assertSame(2, ProfileDocKeys::SCHEMA_VERSION);
        foreach ([null, [], ['name' => 'A'], ['name' => 'A', 'extras' => null], ['extras' => 'junk'], ['extras' => ['it' => null, 'chef' => 'x']]] as $stored) {
            $n = ProfileDoc::normalize($stored);
            $this->assertSame(['common' => [], 'it' => [], 'chef' => []], $n['extras'], json_encode($stored));
        }
        $n = ProfileDoc::normalize(['extras' => ['it' => ['metrics' => ['label' => 'x']]]]);
        $this->assertSame('x', $n['extras']['it']['metrics']['label']);
        $this->assertSame([], $n['extras']['chef']);
    }

    public function test_for_json_turns_empty_families_into_objects(): void
    {
        $j = json_encode(ProfileDoc::forJson(ProfileDoc::normalize(['extras' => ['it' => ['metrics' => ['label' => 'x']]]])));
        $this->assertStringContainsString('"common":{}', $j);
        $this->assertStringContainsString('"chef":{}', $j);
        $this->assertStringContainsString('"it":{"metrics"', $j);
        $this->assertStringContainsString('"extras":{"common":{}', json_encode(ProfileDoc::forJson(ProfileDoc::empty())));
    }

    public function test_theme_is_a_whitelist_with_safe_privacy_defaults(): void
    {
        $this->assertSame(['tone' => 'default', 'accent' => null, 'template' => null, 'privacy' => ['contact_visibility' => 'hidden', 'index_allowed' => false]], ProfileDoc::theme(null));
        $t = ProfileDoc::theme(['tone' => 'darker', 'template' => 'it-min', 'junk' => 1, 'privacy' => ['contact_visibility' => 'public', 'index_allowed' => true, 'x' => 1]]);
        $this->assertSame(['tone' => 'darker', 'accent' => null, 'template' => 'it-min', 'privacy' => ['contact_visibility' => 'public', 'index_allowed' => true]], $t);
        foreach ([null, 'PUBLIC', 'yes', 1, true, [], ''] as $bad) {
            $this->assertSame('hidden', ProfileDoc::theme(['privacy' => ['contact_visibility' => $bad]])['privacy']['contact_visibility'], json_encode($bad));
        }
        foreach (['true', 1, 'yes', null] as $bad) {
            $this->assertFalse(ProfileDoc::theme(['privacy' => ['index_allowed' => $bad]])['privacy']['index_allowed'], json_encode($bad));
        }
        $this->assertSame('hidden', ProfileDoc::theme(['privacy' => 'public'])['privacy']['contact_visibility']);
        $this->assertNull(ProfileDoc::theme(['template' => ['x']])['template']);
        $this->assertNull(ProfileDoc::theme(['template' => ''])['template']);
    }

    // ---- patch: extras sections --------------------------------------------------------------------------------

    public function test_extras_sections_are_registered_and_set_replaces_the_whole_family(): void
    {
        $this->assertContains('extras_it', ProfileDocKeys::sections());
        $r = $this->ap([$this->op('extras_common', ['tagline' => 'Sodda natija', 'stats' => [['value' => '6', 'label' => 'yil']]])]);
        $this->assertSame('Sodda natija', $r->doc['extras']['common']['tagline']);
        $this->assertSame([['kind' => 'added', 'section' => 'extras_common', 'detail' => 'tagline, stats']], $r->changes);
        $r2 = $this->ap([$this->op('extras_common', ['highlight' => 'tez'])], $r->doc);
        $this->assertArrayNotHasKey('tagline', $r2->doc['extras']['common'], 'set replaces the family');
        $this->assertSame('modified', $r2->changes[0]['kind']);
        $r3 = $this->ap([['op' => 'remove', 'section' => 'extras_common', 'index' => null]], $r2->doc);
        $this->assertSame([], $r3->doc['extras']['common']);
        $this->assertSame('removed', $r3->changes[0]['kind']);
        $this->assertFalse($this->ap([$this->op('extras_common', ['tagline' => 'Sodda natija', 'stats' => [['value' => '6', 'label' => 'yil']]])], $r->doc)->changed(), 'same value = no change');
    }

    public function test_extras_ops_reject_path_index_add_and_bad_shapes(): void
    {
        $v = ['tagline' => 'x'];
        $this->expectInvalid(fn () => $this->ap([$this->op('extras_common', $v, 'set', ['path' => 'tagline'])]));
        $this->expectInvalid(fn () => $this->ap([['op' => 'set', 'section' => 'extras_common', 'index' => 0, 'value' => $v]]));
        $this->expectInvalid(fn () => $this->ap([$this->op('extras_common', $v, 'add')]));
        $this->expectInvalid(fn () => $this->ap([$this->op('extras_common', 'text')]));
        $this->expectInvalid(fn () => $this->ap([$this->op('extras_common', ['a', 'b'])]));
        $this->expectInvalid(fn () => $this->ap([$this->op('extras_common', ['tagline' => str_repeat('x', 91)])]));
        $this->expectInvalid(fn () => $this->ap([$this->op('extras_common', ['tagline' => ['x']])]));
        $this->expectInvalid(fn () => $this->ap([$this->op('extras_chef', ['ingredients' => [['slug' => 'uranium', 'label' => 'x']]])]));
        $this->expectInvalid(fn () => $this->ap([$this->op('extras_chef', ['ingredients' => array_fill(0, 9, ['slug' => 'tomato', 'label' => 'x'])])]));
        $this->expectInvalid(fn () => $this->ap([$this->op('extras_common', ['stats' => array_fill(0, 5, ['value' => '1', 'label' => 'x'])])]));
    }

    public function test_unknown_keys_and_html_are_dropped_or_cleaned(): void
    {
        $r = $this->ap([$this->op('extras_common', ['tagline' => '<b>Salom</b> dunyo', 'evil' => 'x', 'stats' => [['value' => '6', 'label' => 'yil', 'z' => 1]]])]);
        $this->assertSame('Salom dunyo', $r->doc['extras']['common']['tagline']);
        $this->assertSame(['tagline', 'stats'], array_keys($r->doc['extras']['common']));
        $this->assertSame(['value' => '6', 'label' => 'yil'], $r->doc['extras']['common']['stats'][0]);
    }

    // ---- orphan cleanup -----------------------------------------------------------------------------------------

    private function docWithExperience(): array
    {
        $doc = ProfileDoc::empty();
        $doc['skills'] = ['PHP', 'Go', 'SQL'];
        $doc['experience'] = [
            ['id' => self::ID1, 'company' => 'Acme', 'title' => 'Dev', 'from' => '2020-01', 'to' => 'present', 'text' => ''],
            ['id' => '22222222-2222-4222-8222-222222222222', 'company' => 'Beta', 'title' => 'Dev', 'from' => '2018-01', 'to' => '2019-12', 'text' => ''],
        ];
        $doc['extras']['common'] = [
            'exp_places' => [self::ID1 => 'Toshkent', '22222222-2222-4222-8222-222222222222' => 'Samarqand', '33333333-3333-4333-8333-333333333333' => 'Orphan'],
            'skill_groups' => [['name' => 'Tillar', 'items' => ['PHP', 'Go']], ['name' => 'Baza', 'items' => ['SQL']]],
        ];

        return $doc;
    }

    public function test_orphan_exp_places_and_skill_group_items_are_cleaned_on_every_apply(): void
    {
        $r = $this->ap([$this->op('name', 'Ali')], $this->docWithExperience());
        $this->assertArrayNotHasKey('33333333-3333-4333-8333-333333333333', $r->doc['extras']['common']['exp_places'], 'already-orphaned entries are dropped by any patch');
        $this->assertSame('Toshkent', $r->doc['extras']['common']['exp_places'][self::ID1]);

        $r = $this->ap([['op' => 'remove', 'section' => 'experience', 'index' => 0]], $this->docWithExperience());
        $this->assertArrayNotHasKey(self::ID1, $r->doc['extras']['common']['exp_places']);
        $this->assertSame(['22222222-2222-4222-8222-222222222222' => 'Samarqand'], $r->doc['extras']['common']['exp_places']);

        $r = $this->ap([['op' => 'remove', 'section' => 'skills', 'index' => 1]], $this->docWithExperience()); // removes Go
        $this->assertSame([['name' => 'Tillar', 'items' => ['PHP']], ['name' => 'Baza', 'items' => ['SQL']]], $r->doc['extras']['common']['skill_groups']);

        $r = $this->ap([$this->op('skills', ['PHP', 'Rust'])], $this->docWithExperience());
        $this->assertSame([['name' => 'Tillar', 'items' => ['PHP']]], $r->doc['extras']['common']['skill_groups'], 'SQL group is empty and removed');

        $r = $this->ap([['op' => 'set', 'section' => 'skills', 'index' => 0, 'value' => 'php8']], $this->docWithExperience()); // rename PHP
        $this->assertSame(['Go'], $r->doc['extras']['common']['skill_groups'][0]['items']);
    }

    public function test_skill_groups_store_text_and_match_case_insensitively(): void
    {
        $doc = $this->docWithExperience();
        $doc['skills'] = ['php', 'go', 'sql'];
        $r = $this->ap([$this->op('name', 'Ali')], $doc);
        $this->assertSame(['PHP', 'Go'], $r->doc['extras']['common']['skill_groups'][0]['items'], 'kept as written (matched ignoring case)');
    }

    // ---- design: template and privacy ---------------------------------------------------------------------------

    public function test_design_template_is_validated_against_the_registry(): void
    {
        $r = $this->ap([$this->op('design', ['template' => 'plain'])]);
        $this->assertSame('plain', $r->theme['template']);
        $this->assertSame([['kind' => 'modified', 'section' => 'design', 'detail' => 'template: plain']], $r->changes);
        $this->expectInvalid(fn () => $this->ap([$this->op('design', ['template' => 'no-such'])]));
        $this->expectInvalid(fn () => $this->ap([$this->op('design', ['template' => ['x']])]));
        $r = $this->ap([$this->op('design', ['template' => null])], theme: ['template' => 'plain']);
        $this->assertNull($r->theme['template']);
    }

    public function test_hidden_template_is_kept_but_cannot_be_newly_chosen(): void
    {
        config(['profile.templates' => ['plain' => ['status' => 'active'], 'old' => ['status' => 'hidden']]]);
        $this->assertSame('old', $this->ap([$this->op('name', 'Ali')], theme: ['template' => 'old'])->theme['template'], 'an unrelated patch keeps the hidden template');
        $this->assertFalse($this->ap([$this->op('design', ['template' => 'old'])], theme: ['template' => 'old'])->changed(), 're-selecting the current hidden template is a no-op');
        $this->expectInvalid(fn () => $this->ap([$this->op('design', ['template' => 'old'])]));
    }

    public function test_privacy_is_only_writable_by_a_privileged_caller(): void
    {
        $v = ['privacy' => ['contact_visibility' => 'public']];
        $this->expectInvalid(fn () => $this->ap([$this->op('design', $v)]));
        $this->expectInvalid(fn () => $this->ap([$this->op('design', ['tone' => 'darker'] + $v)]));
        $this->expectInvalid(fn () => $this->ap([$this->op('design', ['privacy' => null])]));
        $r = $this->ap([$this->op('design', $v)], privileged: true);
        $this->assertSame('public', $r->theme['privacy']['contact_visibility']);
        $this->assertSame([['kind' => 'modified', 'section' => 'design', 'detail' => 'privacy']], $r->changes);
        $this->assertTrue($this->ap([$this->op('design', ['privacy' => ['index_allowed' => true]])], theme: $r->theme, privileged: true)->theme['privacy']['index_allowed']);
        $this->expectInvalid(fn () => $this->ap([$this->op('design', ['privacy' => ['contact_visibility' => 'friends']])], privileged: true));
        $this->expectInvalid(fn () => $this->ap([$this->op('design', ['privacy' => ['index_allowed' => 'yes']])], privileged: true));
        $this->expectInvalid(fn () => $this->ap([$this->op('design', ['privacy' => 'public'])], privileged: true));
        $this->assertFalse($this->ap([$this->op('design', $v)], theme: $r->theme, privileged: true)->changed());
    }

    // ---- verified / evidence --------------------------------------------------------------------------------------

    private function metrics(array $more = []): array
    {
        return $more + ['label' => 'javob vaqti', 'from' => '420', 'to' => '110', 'unit' => 'ms'];
    }

    public function test_incoming_verified_is_dropped_and_unverified_metrics_are_removed_with_a_warning(): void
    {
        $r = $this->ap([$this->op('extras_it', ['metrics' => $this->metrics(['verified' => 'chat'])])], evidence: 'salom');
        $this->assertArrayNotHasKey('metrics', $r->doc['extras']['it']);
        $this->assertSame(['metrics_unverified'], $r->warnings);
        $this->assertFalse($r->changed());
        $r = $this->ap([$this->op('extras_it', ['metrics' => $this->metrics(['verified' => 'cv'])])]);
        $this->assertSame(['metrics_unverified'], $r->warnings, 'no evidence at all');
    }

    public function test_metrics_are_verified_only_by_the_users_text_and_the_source_is_set_by_the_server(): void
    {
        $r = $this->ap([$this->op('extras_it', ['metrics' => $this->metrics()])], evidence: 'Javob vaqtini 420 ms dan 110 ms gacha tushirdim', source: 'chat');
        $this->assertSame('chat', $r->doc['extras']['it']['metrics']['verified']);
        $this->assertSame([], $r->warnings);
        $r = $this->ap([$this->op('extras_it', ['metrics' => $this->metrics()])], evidence: 'CV: ... 420 ms ... 110 ms ...', source: 'cv');
        $this->assertSame('cv', $r->doc['extras']['it']['metrics']['verified']);
        $this->assertSame([['kind' => 'added', 'section' => 'extras_it', 'detail' => 'metrics']], $r->changes);
    }

    public function test_numbers_the_ai_wrote_into_the_doc_in_the_same_patch_are_not_evidence(): void
    {
        $r = $this->ap([
            $this->op('experience', ['company' => 'Acme', 'title' => 'Dev', 'text' => 'Javob vaqti 420 ms dan 110 ms gacha'], 'add'),
            $this->op('extras_it', ['metrics' => $this->metrics()]),
        ], evidence: 'Acme da dasturchi bo\'lib ishladim');
        $this->assertArrayNotHasKey('metrics', $r->doc['extras']['it']);
        $this->assertSame(['metrics_unverified'], $r->warnings);
        $this->assertStringContainsString('420', $r->doc['experience'][0]['text'], 'the experience text itself is still applied');
    }

    private function verifiedDoc(): array
    {
        $doc = ProfileDoc::empty();
        $doc['bio'] = 'Bio';
        $doc['extras']['it']['metrics'] = $this->metrics(['verified' => 'chat']);

        return $doc;
    }

    public function test_an_unrelated_patch_keeps_the_existing_verified_flag(): void
    {
        $r = $this->ap([$this->op('bio', 'Yangi bio')], $this->verifiedDoc());
        $this->assertSame('chat', $r->doc['extras']['it']['metrics']['verified'], 'validateStored keeps a valid stored flag');
        $r = $this->ap([$this->op('skills', 'PHP', 'add')], $this->verifiedDoc());
        $this->assertSame('chat', $r->doc['extras']['it']['metrics']['verified']);
    }

    public function test_same_from_to_keeps_the_previous_flag_without_new_evidence(): void
    {
        $r = $this->ap([$this->op('extras_it', ['metrics' => $this->metrics(['label' => 'boshqa nom', 'unit' => 'sek'])])], $this->verifiedDoc(), evidence: 'hech narsa');
        $this->assertSame('chat', $r->doc['extras']['it']['metrics']['verified']);
        $this->assertSame('boshqa nom', $r->doc['extras']['it']['metrics']['label']);
        $r = $this->ap([$this->op('extras_it', ['metrics' => ['label' => 'x', 'from' => '420', 'to' => '111', 'unit' => 'ms']])], $this->verifiedDoc(), evidence: 'hech narsa');
        $this->assertArrayNotHasKey('metrics', $r->doc['extras']['it'], 'changed values need fresh evidence');
        $this->assertSame(['metrics_unverified'], $r->warnings);
    }

    public function test_a_stored_flag_outside_the_allowed_list_is_dropped_and_doc_is_not_a_valid_source(): void
    {
        foreach (['doc', 'admin', true, 1, null, ''] as $bad) {
            $doc = ProfileDoc::empty();
            $doc['extras']['it']['metrics'] = $this->metrics(['verified' => $bad]);
            $out = (new ProfileDocValidator())->validateStored($doc);
            $this->assertArrayNotHasKey('verified', $out['extras']['it']['metrics'], json_encode($bad));
        }
        foreach (['chat', 'cv', 'user_edit'] as $good) {
            $doc = ProfileDoc::empty();
            $doc['extras']['it']['metrics'] = $this->metrics(['verified' => $good]);
            $this->assertSame($good, (new ProfileDocValidator())->validateStored($doc)['extras']['it']['metrics']['verified']);
        }
    }

    public function test_validate_incoming_always_drops_verified(): void
    {
        $doc = ProfileDoc::empty();
        $doc['extras']['it']['metrics'] = $this->metrics(['verified' => 'user_edit']);
        $this->assertArrayNotHasKey('verified', (new ProfileDocValidator())->validateIncoming($doc)['extras']['it']['metrics']);
        $this->assertSame('user_edit', (new ProfileDocValidator())->validateStored($doc)['extras']['it']['metrics']['verified']);
    }

    public function test_hostile_ingredient_and_dish_fields_are_cleaned(): void
    {
        $r = $this->ap([$this->op('extras_chef', [
            'ingredients' => [['slug' => 'tomato', 'label' => '<i>Issiq</i> sex'], ['slug' => 'lemon', 'label' => 'Sovuq']],
            'signature_dishes' => [['name' => 'Palov<script>', 'text' => 'Devzira']],
        ])]);
        $this->assertSame('Issiq sex', $r->doc['extras']['chef']['ingredients'][0]['label']);
        $this->assertSame('Palov', $r->doc['extras']['chef']['signature_dishes'][0]['name']);
    }
}
