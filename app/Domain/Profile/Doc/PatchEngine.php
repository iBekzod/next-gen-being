<?php

namespace App\Domain\Profile\Doc;

use App\Domain\Profile\Templates\TemplateRegistry;

/**
 * Applies AI `ops` to a profile document. The model never writes paths or HTML: it can only name a whitelisted
 * `section` plus an optional list `index`. The whole patch is applied to a COPY and every touched value goes through
 * ProfileDocValidator; any violation throws InvalidProfileDoc and nothing is changed (all-or-nothing).
 *
 * Op = {op: set|add|remove, section, index: int|null, value}
 *  - scalar sections (name, role, bio, location): set (value string) | remove
 *  - list sections: add (index null = append, else insert before index) | set (index = replace item; null = replace whole list) | remove (index required)
 *  - design: set {tone?, accent?, template?} (privacy only for a $privileged caller) ; language: set "uz|uz-Cyrl|ru|en"
 *  - extras_common|extras_it|extras_chef: set (whole family object) | remove; no path, no index, no add
 */
final class PatchEngine
{
    private ProfileDocValidator $v;

    public function __construct(?ProfileDocValidator $validator = null)
    {
        $this->v = $validator ?? new ProfileDocValidator();
    }

    /**
     * @param array $doc current data (ProfileDoc shape), $theme the stored theme, $lang current profile_lang
     * @param list<array> $ops
     * @param bool $privileged only the owner's own privacy endpoint passes true: an AI/CV patch can never touch design.privacy
     * @param ?string $evidenceText what the USER wrote (chat message / masked CV text): the only thing that can verify a metric
     * @param string $evidenceSource chat|cv: stored as `verified` when the evidence matches
     * @throws InvalidProfileDoc
     */
    public function apply(array $doc, array $theme, ?string $lang, array $ops, bool $privileged = false, ?string $evidenceText = null, string $evidenceSource = 'chat'): PatchResult
    {
        $doc = ProfileDoc::normalize($doc);
        $theme = ProfileDoc::theme($theme);
        $before = [$doc, $theme, $lang];
        $changes = [];
        $patch = [];
        $warnings = [];

        foreach ($ops as $i => $op) {
            if (! is_array($op)) {
                throw new InvalidProfileDoc("op #$i is not an object");
            }
            $kind = $op['op'] ?? null;
            $section = $op['section'] ?? null;
            $index = $op['index'] ?? null;
            if (! in_array($kind, ['set', 'add', 'remove'], true)) {
                throw new InvalidProfileDoc("op #$i: unknown op");
            }
            if (! is_string($section) || ! in_array($section, ProfileDocKeys::sections(), true)) {
                throw new InvalidProfileDoc("op #$i: unknown section");
            }
            if ($index !== null && (! is_int($index) || $index < 0)) {
                throw new InvalidProfileDoc("op #$i: index must be a non-negative integer or null");
            }
            if (isset(ProfileDocKeys::EXTRAS[$section]) && ($index !== null || array_key_exists('path', $op) || ! in_array($kind, ['set', 'remove'], true))) {
                throw new InvalidProfileDoc("op #$i: $section takes set/remove of the whole object, no path/index");
            }
            $hasValue = array_key_exists('value', $op);

            if (isset(ProfileDocKeys::SCALARS[$section])) {
                $this->scalar($doc, $changes, $section, $kind, $index, $hasValue, $op['value'] ?? null);
            } elseif (ProfileDocKeys::isList($section)) {
                $this->listOp($doc, $changes, $section, $kind, $index, $hasValue, $op['value'] ?? null);
            } elseif ($section === 'design') {
                $this->design($theme, $changes, $kind, $hasValue, $op['value'] ?? null, $privileged);
            } elseif (isset(ProfileDocKeys::EXTRAS[$section])) {
                $this->extras($doc, ProfileDocKeys::EXTRAS[$section], $kind, $hasValue, $op['value'] ?? null);
            } else {
                $this->language($lang, $changes, $kind, $hasValue, $op['value'] ?? null);
            }
            $patch[] = ['op' => $kind, 'section' => $section, 'index' => $index] + ($hasValue ? ['value' => $op['value']] : []);
        }

        $doc = $this->v->validateStored($doc); // whole-document pass: limits, shape, orphan cleanup, keeps a valid stored `verified`
        $this->verifyMetrics($doc, $before[0], $evidenceText, $evidenceSource, $warnings);
        foreach (ProfileDocKeys::EXTRAS as $section => $family) { // extras changes are diffed AFTER cleanup/verification so they report what really changed
            if (($before[0]['extras'][$family] ?? []) !== $doc['extras'][$family]) {
                $old = $before[0]['extras'][$family] ?? [];
                $kind = $old === [] ? 'added' : ($doc['extras'][$family] === [] ? 'removed' : 'modified');
                $changes[] = $this->change($kind, $section, implode(', ', array_keys($doc['extras'][$family] === [] ? $old : $doc['extras'][$family])));
            }
        }
        $dirty = [$doc, $theme, $lang] !== $before;

        return new PatchResult($doc, $theme, $lang, $changes, $patch, $dirty, $warnings);
    }

    private function scalar(array &$doc, array &$changes, string $s, string $kind, ?int $index, bool $hasValue, mixed $value): void
    {
        if ($index !== null) {
            throw new InvalidProfileDoc("$s takes no index");
        }
        if ($kind === 'add') {
            throw new InvalidProfileDoc("$s cannot be added to, use set");
        }
        $old = (string) $doc[$s];
        if ($kind === 'remove') {
            if ($old !== '') {
                $changes[] = $this->change('removed', $s, $old);
            }
            $doc[$s] = '';

            return;
        }
        if (! $hasValue || ! is_string($value)) {
            throw new InvalidProfileDoc("$s needs a string value");
        }
        $new = $this->v->str($value, ProfileDocKeys::SCALARS[$s], $s, multiline: $s === 'bio');
        if ($new === $old) {
            return;
        }
        $doc[$s] = $new;
        if ($new === '') {
            $changes[] = $this->change('removed', $s, $old);
        } else {
            $changes[] = $this->change($old === '' ? 'added' : 'modified', $s, $new);
        }
    }

    private function listOp(array &$doc, array &$changes, string $s, string $kind, ?int $index, bool $hasValue, mixed $value): void
    {
        $list = $doc[$s];
        $max = ProfileDocKeys::LISTS[$s];
        $n = count($list);

        if ($kind === 'remove') {
            if ($index === null || $index >= $n) {
                throw new InvalidProfileDoc("$s: remove needs an existing index");
            }
            $changes[] = $this->change('removed', $s, $this->label($s, $list[$index]));
            array_splice($list, $index, 1);
        } elseif ($kind === 'add') {
            if (! $hasValue) {
                throw new InvalidProfileDoc("$s: add needs a value");
            }
            if ($index !== null && $index > $n) {
                throw new InvalidProfileDoc("$s: index past the end");
            }
            $item = $this->v->item($s, $value);
            if ($s === 'skills' && $this->hasSkill($list, $item)) {
                $doc[$s] = $list;

                return; // already there: no-op
            }
            if ($n >= $max) {
                throw new InvalidProfileDoc("$s allows at most $max items");
            }
            array_splice($list, $index ?? $n, 0, [$item]);
            $changes[] = $this->change('added', $s, $this->label($s, $item));
        } else { // set
            if (! $hasValue) {
                throw new InvalidProfileDoc("$s: set needs a value");
            }
            if ($index === null) {
                if (! is_array($value) || ! array_is_list($value)) {
                    throw new InvalidProfileDoc("$s: set without index needs a list");
                }
                if (count($value) > $max) {
                    throw new InvalidProfileDoc("$s allows at most $max items");
                }
                $new = array_map(fn ($it) => $this->v->item($s, $it), $value);
                if ($s === 'skills') {
                    $new = $this->dedupeSkills($new);
                }
                foreach ($new as $it) {
                    $changes[] = $this->change('added', $s, $this->label($s, $it));
                }
                foreach ($list as $it) {
                    $changes[] = $this->change('removed', $s, $this->label($s, $it));
                }
                $list = $new;
            } else {
                if ($index >= $n) {
                    throw new InvalidProfileDoc("$s: no item at index $index");
                }
                $item = $this->v->item($s, $value);
                if (is_array($item) && is_array($list[$index]) && isset($list[$index]['id'])) {
                    $item['id'] = $list[$index]['id']; // editing keeps the identity
                }
                if ($item !== $list[$index]) {
                    $changes[] = $this->change('modified', $s, $this->label($s, $item));
                }
                $list[$index] = $item;
            }
        }
        $doc[$s] = $list;
    }

    private function design(array &$theme, array &$changes, string $kind, bool $hasValue, mixed $value, bool $privileged): void
    {
        if ($kind !== 'set' || ! $hasValue || ! is_array($value)) {
            throw new InvalidProfileDoc('design supports set with an object');
        }
        if (array_key_exists('privacy', $value) && ! $privileged) {
            throw new InvalidProfileDoc('privacy is not patchable');
        }
        $new = $theme;
        if (array_key_exists('tone', $value)) {
            if (! in_array($value['tone'], ProfileDocKeys::TONES, true)) {
                throw new InvalidProfileDoc('unknown tone');
            }
            $new['tone'] = $value['tone'];
        }
        if (array_key_exists('accent', $value)) {
            if ($value['accent'] !== null && (! is_string($value['accent']) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $value['accent']))) {
                throw new InvalidProfileDoc('accent must be #rrggbb');
            }
            $new['accent'] = $value['accent'] === null ? null : strtolower($value['accent']);
        }
        $templateChanged = false;
        if (array_key_exists('template', $value)) {
            $t = $value['template'];
            if ($t !== null && ! is_string($t)) {
                throw new InvalidProfileDoc('template must be an id or null');
            }
            if ($t !== null && $t !== $theme['template'] && ! TemplateRegistry::isActive($t)) {
                throw new InvalidProfileDoc('unknown template');
            }
            $templateChanged = $t !== $theme['template'];
            $new['template'] = $t;
        }
        $privacyChanged = false;
        if (array_key_exists('privacy', $value)) {
            $p = $value['privacy'];
            if (! is_array($p) || array_is_list($p) || array_diff(array_keys($p), ['contact_visibility', 'index_allowed'])) {
                throw new InvalidProfileDoc('privacy must be {contact_visibility?, index_allowed?}');
            }
            if (array_key_exists('contact_visibility', $p)) {
                if (! in_array($p['contact_visibility'], ProfileDocKeys::CONTACT_VISIBILITY, true)) {
                    throw new InvalidProfileDoc('contact_visibility must be hidden|public');
                }
                $new['privacy']['contact_visibility'] = $p['contact_visibility'];
            }
            if (array_key_exists('index_allowed', $p)) {
                if (! is_bool($p['index_allowed'])) {
                    throw new InvalidProfileDoc('index_allowed must be a boolean');
                }
                $new['privacy']['index_allowed'] = $p['index_allowed'];
            }
            $privacyChanged = $new['privacy'] !== $theme['privacy'];
        }
        if (($new['tone'] !== $theme['tone'] || $new['accent'] !== $theme['accent'])) {
            $changes[] = $this->change('modified', 'design', trim(($new['tone'] ?? '').' '.($new['accent'] ?? '')));
        }
        if ($templateChanged) {
            $changes[] = $this->change('modified', 'design', 'template: '.($new['template'] ?? 'plain'));
        }
        if ($privacyChanged) {
            $changes[] = $this->change('modified', 'design', 'privacy');
        }
        $theme = $new;
    }

    private function extras(array &$doc, string $family, string $kind, bool $hasValue, mixed $value): void
    {
        if ($kind === 'remove') {
            $doc['extras'][$family] = [];

            return;
        }
        if (! $hasValue || ! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new InvalidProfileDoc("extras_$family: set needs an object");
        }
        // whole family replaced; a `verified` the sender wrote is dropped here and re-earned in verifyMetrics()
        $doc['extras'][$family] = $this->v->extrasFamily($family, $value, keepVerified: false);
    }

    /**
     * A metric is shown only when the numbers are backed by the user's own text. Evidence is validated AFTER the document
     * is clean. Same from/to as before keeps the earlier verification; anything else needs fresh evidence or is removed.
     */
    private function verifyMetrics(array &$doc, array $before, ?string $evidenceText, string $source, array &$warnings): void
    {
        $now = $doc['extras']['it']['metrics'] ?? null;
        if ($now === null || isset($now['verified'])) {
            return; // nothing to check, or an untouched stored (already validated) flag
        }
        $old = $before['extras']['it']['metrics'] ?? null;
        if (is_array($old) && isset($old['verified']) && ExtrasEvidence::sameValues($old, $now)) {
            $doc['extras']['it']['metrics']['verified'] = $old['verified'];

            return;
        }
        if (in_array($source, ['chat', 'cv'], true) && ExtrasEvidence::verify($now, $evidenceText)) {
            $doc['extras']['it']['metrics']['verified'] = $source;

            return;
        }
        unset($doc['extras']['it']['metrics']);
        $warnings[] = 'metrics_unverified';
    }

    private function language(?string &$lang, array &$changes, string $kind, bool $hasValue, mixed $value): void
    {
        if ($kind !== 'set' || ! $hasValue || ! in_array($value, ProfileDocKeys::LANGS, true)) {
            throw new InvalidProfileDoc('language must be set to one of '.implode('|', ProfileDocKeys::LANGS));
        }
        if ($value !== $lang) {
            $changes[] = $this->change($lang === null ? 'added' : 'modified', 'language', $value);
        }
        $lang = $value;
    }

    private function hasSkill(array $list, string $skill): bool
    {
        foreach ($list as $s) {
            if (mb_strtolower($s) === mb_strtolower($skill)) {
                return true;
            }
        }

        return false;
    }

    private function dedupeSkills(array $skills): array
    {
        $out = [];
        foreach ($skills as $s) {
            if (! $this->hasSkill($out, $s)) {
                $out[] = $s;
            }
        }

        return $out;
    }

    /** Short human label of an item for Change.detail. */
    private function label(string $section, mixed $item): string
    {
        if (is_string($item)) {
            return $item;
        }

        return match ($section) {
            'experience' => implode(', ', array_filter([$item['title'], $item['company']])),
            'education' => implode(', ', array_filter([$item['degree'], $item['school']])),
            'projects' => $item['name'],
            'languages' => trim($item['name'].' '.$item['level']),
            'links' => $item['label'] !== '' ? $item['label'] : $item['url'],
            default => '',
        };
    }

    private function change(string $kind, string $section, string $detail): array
    {
        $detail = preg_replace('/\s+/u', ' ', $detail) ?? $detail;
        if (mb_strlen($detail) > 80) {
            $detail = mb_substr($detail, 0, 79).'…';
        }

        return ['kind' => $kind, 'section' => $section, 'detail' => $detail];
    }
}
