<?php

namespace App\Domain\Profile\Doc;

/**
 * Applies AI `ops` to a profile document. The model never writes paths or HTML: it can only name a whitelisted
 * `section` plus an optional list `index`. The whole patch is applied to a COPY and every touched value goes through
 * ProfileDocValidator; any violation throws InvalidProfileDoc and nothing is changed (all-or-nothing).
 *
 * Op = {op: set|add|remove, section, index: int|null, value}
 *  - scalar sections (name, role, bio, location): set (value string) | remove
 *  - list sections: add (index null = append, else insert before index) | set (index = replace item; null = replace whole list) | remove (index required)
 *  - design: set {tone?, accent?} ; language: set "uz|uz-Cyrl|ru|en"
 */
final class PatchEngine
{
    private ProfileDocValidator $v;

    public function __construct(?ProfileDocValidator $validator = null)
    {
        $this->v = $validator ?? new ProfileDocValidator();
    }

    /**
     * @param array $doc current data (ProfileDoc shape), $theme {tone, accent}, $lang current profile_lang
     * @param list<array> $ops
     * @throws InvalidProfileDoc
     */
    public function apply(array $doc, array $theme, ?string $lang, array $ops): PatchResult
    {
        $doc = ProfileDoc::normalize($doc);
        $theme = ProfileDoc::theme($theme);
        $before = [$doc, $theme, $lang];
        $changes = [];
        $patch = [];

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
            $hasValue = array_key_exists('value', $op);

            if (isset(ProfileDocKeys::SCALARS[$section])) {
                $this->scalar($doc, $changes, $section, $kind, $index, $hasValue, $op['value'] ?? null);
            } elseif (ProfileDocKeys::isList($section)) {
                $this->listOp($doc, $changes, $section, $kind, $index, $hasValue, $op['value'] ?? null);
            } elseif ($section === 'design') {
                $this->design($theme, $changes, $kind, $hasValue, $op['value'] ?? null);
            } else {
                $this->language($lang, $changes, $kind, $hasValue, $op['value'] ?? null);
            }
            $patch[] = ['op' => $kind, 'section' => $section, 'index' => $index] + ($hasValue ? ['value' => $op['value']] : []);
        }

        $doc = $this->v->validate($doc); // whole-document pass: limits, shape
        $dirty = [$doc, $theme, $lang] !== $before;

        return new PatchResult($doc, $theme, $lang, $changes, $patch, $dirty);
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

    private function design(array &$theme, array &$changes, string $kind, bool $hasValue, mixed $value): void
    {
        if ($kind !== 'set' || ! $hasValue || ! is_array($value)) {
            throw new InvalidProfileDoc('design supports set with an object');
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
        if ($new !== $theme) {
            $changes[] = $this->change('modified', 'design', trim(($new['tone'] ?? '').' '.($new['accent'] ?? '')));
        }
        $theme = $new;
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
