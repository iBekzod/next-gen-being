<?php

namespace App\Domain\Profile\Doc;

use Illuminate\Support\Str;

/**
 * Cleans and validates a profile document (v1). Strings: NFC, control chars and HTML tags removed, trimmed, length-capped
 * by REJECTING (an over-long AI value is a bad output, not something to cut silently). Whitelist only: unknown keys are dropped.
 */
final class ProfileDocValidator
{
    private const ITEM_ID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /** Document that comes from outside (AI/client): a `verified` flag in it is never trusted. */
    public function validateIncoming(array $doc): array
    {
        return $this->validateDoc($doc, keepVerified: false);
    }

    /** Whole stored document (end of every patch, restore): keeps a `verified` flag that is on the allowed list. */
    public function validateStored(array $doc): array
    {
        return $this->validateDoc($doc, keepVerified: true);
    }

    /** @deprecated kept for existing callers: same as validateStored */
    public function validate(array $doc): array
    {
        return $this->validateStored($doc);
    }

    private function validateDoc(array $doc, bool $keepVerified): array
    {
        $out = ProfileDoc::empty();
        foreach (ProfileDocKeys::SCALARS as $k => $max) {
            $out[$k] = $this->str($doc[$k] ?? '', $max, $k, multiline: $k === 'bio');
        }
        foreach (ProfileDocKeys::LISTS as $k => $max) {
            $list = $doc[$k] ?? [];
            if (! is_array($list) || ! array_is_list($list)) {
                throw new InvalidProfileDoc("$k must be a list");
            }
            if (count($list) > $max) {
                throw new InvalidProfileDoc("$k allows at most $max items");
            }
            $out[$k] = array_map(fn ($item) => $this->item($k, $item), $list);
        }
        $out['skills'] = array_values($out['skills']);
        $c = $doc['contacts'] ?? [];
        $out['contacts'] = [
            'email' => $this->nullableStr($c['email'] ?? null, 120, 'contacts.email'),
            'phone' => $this->nullableStr($c['phone'] ?? null, 30, 'contacts.phone'),
            'telegram' => $this->nullableStr($c['telegram'] ?? null, 60, 'contacts.telegram'),
        ];
        if ($out['contacts']['email'] !== null && ! filter_var($out['contacts']['email'], FILTER_VALIDATE_EMAIL)) {
            throw new InvalidProfileDoc('contacts.email is not an email');
        }
        $out['extras'] = $this->extras(is_array($doc['extras'] ?? null) ? $doc['extras'] : [], $keepVerified);
        $this->dropOrphans($out);
        if (strlen(json_encode($out['extras'], JSON_UNESCAPED_UNICODE)) > ProfileDocKeys::EXTRAS_MAX_BYTES) {
            throw new InvalidProfileDoc('extras are too large');
        }
        if (strlen(json_encode($out, JSON_UNESCAPED_UNICODE)) > ProfileDocKeys::DATA_MAX_BYTES) {
            throw new InvalidProfileDoc('profile data is too large');
        }

        return $out;
    }

    /** @return array{common:array,it:array,chef:array} families are objects (assoc arrays), empty ones stay [] */
    public function extras(array $extras, bool $keepVerified = false): array
    {
        $out = [];
        foreach (ProfileDocKeys::EXTRAS as $family) {
            $v = $extras[$family] ?? [];
            $out[$family] = is_array($v) && ($v === [] || ! array_is_list($v)) ? $this->extrasFamily($family, $v, $keepVerified) : [];
        }

        return $out;
    }

    /** One family object. Unknown keys are dropped, out-of-range values REJECT, empty values are omitted. */
    public function extrasFamily(string $family, array $v, bool $keepVerified = false): array
    {
        if ($v !== [] && array_is_list($v)) {
            throw new InvalidProfileDoc("extras.$family must be an object");
        }
        $o = [];
        if ($family === 'common') {
            $this->put($o, 'tagline', $this->str($v['tagline'] ?? '', 90, 'tagline'));
            $this->put($o, 'highlight', $this->str($v['highlight'] ?? '', 60, 'highlight'));
            $this->put($o, 'stats', $this->objList($v['stats'] ?? [], 4, 'stats', fn ($i) => [
                'value' => $this->req($this->str($i['value'] ?? '', 6, 'stats.value'), 'stats.value'), 'label' => $this->req($this->str($i['label'] ?? '', 24, 'stats.label'), 'stats.label'),
            ]));
            $this->put($o, 'skill_groups', $this->objList($v['skill_groups'] ?? [], 4, 'skill_groups', function ($i) {
                $items = $i['items'] ?? [];
                if (! is_array($items) || ! array_is_list($items) || count($items) > 12) {
                    throw new InvalidProfileDoc('skill_groups.items must be a list of at most 12');
                }

                return ['name' => $this->req($this->str($i['name'] ?? '', 24, 'skill_groups.name'), 'skill_groups.name'),
                    'items' => array_values(array_filter(array_map(fn ($x) => $this->str($x, 40, 'skill_groups.items[]'), $items), fn ($x) => $x !== ''))];
            }));
            $places = $v['exp_places'] ?? [];
            if (! is_array($places) || ($places !== [] && array_is_list($places))) {
                throw new InvalidProfileDoc('exp_places must be an object');
            }
            $pl = [];
            foreach ($places as $id => $place) {
                $t = $this->str($place, 40, 'exp_places');
                if (is_string($id) && preg_match(self::ITEM_ID, $id) && $t !== '') {
                    $pl[$id] = $t;
                }
            }
            $this->put($o, 'exp_places', $pl);
        } elseif ($family === 'it') {
            $m = $v['metrics'] ?? null;
            if ($m !== null && $m !== []) {
                if (! is_array($m) || array_is_list($m)) {
                    throw new InvalidProfileDoc('metrics must be an object');
                }
                $mm = ['label' => $this->req($this->str($m['label'] ?? '', 30, 'metrics.label'), 'metrics.label'),
                    'from' => $this->req($this->str($m['from'] ?? '', 12, 'metrics.from'), 'metrics.from'),
                    'to' => $this->req($this->str($m['to'] ?? '', 12, 'metrics.to'), 'metrics.to'),
                    'unit' => $this->str($m['unit'] ?? '', 8, 'metrics.unit')];
                if ($keepVerified && is_string($m['verified'] ?? null) && in_array($m['verified'], ProfileDocKeys::METRIC_VERIFIED, true)) {
                    $mm['verified'] = $m['verified'];
                }
                $o['metrics'] = $mm;
            }
        } else { // chef
            $this->put($o, 'ingredients', $this->objList($v['ingredients'] ?? [], 8, 'ingredients', function ($i) {
                $slug = $i['slug'] ?? null;
                if (! is_string($slug) || ! in_array($slug, ProfileDocKeys::CHEF_INGREDIENTS, true)) {
                    throw new InvalidProfileDoc('unknown ingredient');
                }

                return ['slug' => $slug, 'label' => $this->req($this->str($i['label'] ?? '', 24, 'ingredients.label'), 'ingredients.label')];
            }));
            $this->put($o, 'signature_dishes', $this->objList($v['signature_dishes'] ?? [], 4, 'signature_dishes', fn ($i) => [
                'name' => $this->req($this->str($i['name'] ?? '', 80, 'signature_dishes.name'), 'signature_dishes.name'), 'text' => $this->str($i['text'] ?? '', 300, 'signature_dishes.text', true),
            ]));
        }

        return $o;
    }

    private function put(array &$o, string $k, mixed $v): void
    {
        if ($v !== '' && $v !== [] && $v !== null) {
            $o[$k] = $v;
        }
    }

    private function req(string $v, string $field): string
    {
        if ($v === '') {
            throw new InvalidProfileDoc("$field is required");
        }

        return $v;
    }

    /** @param callable(array):array $each */
    private function objList(mixed $list, int $max, string $field, callable $each): array
    {
        if (! is_array($list) || ($list !== [] && ! array_is_list($list))) {
            throw new InvalidProfileDoc("$field must be a list");
        }
        if (count($list) > $max) {
            throw new InvalidProfileDoc("$field allows at most $max items");
        }
        $out = [];
        foreach ($list as $i) {
            if (! is_array($i) || array_is_list($i)) {
                throw new InvalidProfileDoc("$field item must be an object");
            }
            $out[] = $each($i);
        }

        return $out;
    }

    /** extras that point at things that no longer exist go (patch, restore of an older shape, any whole-document pass) */
    private function dropOrphans(array &$doc): void
    {
        $c = &$doc['extras']['common'];
        if (isset($c['exp_places'])) {
            $ids = array_filter(array_column($doc['experience'], 'id'));
            $c['exp_places'] = array_intersect_key($c['exp_places'], array_flip($ids));
            if ($c['exp_places'] === []) {
                unset($c['exp_places']);
            }
        }
        if (isset($c['skill_groups'])) {
            $byLower = [];
            foreach ($doc['skills'] as $sk) {
                $byLower[mb_strtolower($sk)] = true;
            }
            $groups = [];
            foreach ($c['skill_groups'] as $g) {
                $items = [];
                foreach ($g['items'] as $it) {
                    if (isset($byLower[mb_strtolower($it)])) {
                        $items[] = $it;
                    }
                }
                if ($items !== []) {
                    $groups[] = ['name' => $g['name'], 'items' => array_values(array_unique($items))];
                }
            }
            $groups === [] ? $c = array_diff_key($c, ['skill_groups' => 1]) : $c['skill_groups'] = $groups;
        }
    }

    /** Validates ONE list item (used by the patch engine before it touches the document). */
    public function item(string $section, mixed $item): mixed
    {
        if ($section === 'skills') {
            $s = $this->str($item, 40, 'skills[]');
            if ($s === '') {
                throw new InvalidProfileDoc('skill must not be empty');
            }

            return $s;
        }
        if (! is_array($item) || array_is_list($item)) {
            throw new InvalidProfileDoc("$section item must be an object");
        }
        $id = isset($item['id']) && is_string($item['id']) && preg_match(self::ITEM_ID, $item['id']) ? $item['id'] : null;

        switch ($section) {
            case 'experience':
                $o = ['company' => $this->str($item['company'] ?? '', 80, 'company'), 'title' => $this->str($item['title'] ?? '', 80, 'title'),
                    'from' => $this->month($item['from'] ?? null, false), 'to' => $this->month($item['to'] ?? null, true), 'text' => $this->str($item['text'] ?? '', 600, 'text', true)];
                if ($o['company'] === '' && $o['title'] === '') {
                    throw new InvalidProfileDoc('experience needs a company or a title');
                }
                break;
            case 'education':
                $o = ['school' => $this->str($item['school'] ?? '', 80, 'school'), 'degree' => $this->str($item['degree'] ?? '', 80, 'degree'),
                    'from' => $this->month($item['from'] ?? null, false), 'to' => $this->month($item['to'] ?? null, true)];
                if ($o['school'] === '' && $o['degree'] === '') {
                    throw new InvalidProfileDoc('education needs a school or a degree');
                }
                break;
            case 'projects':
                $o = ['name' => $this->str($item['name'] ?? '', 80, 'name'), 'url' => $this->url($item['url'] ?? null, ['https']), 'text' => $this->str($item['text'] ?? '', 600, 'text', true)];
                if ($o['name'] === '') {
                    throw new InvalidProfileDoc('project needs a name');
                }
                break;
            case 'languages':
                $o = ['name' => $this->str($item['name'] ?? '', 40, 'name'), 'level' => $this->str($item['level'] ?? '', 20, 'level')];
                if ($o['name'] === '') {
                    throw new InvalidProfileDoc('language needs a name');
                }

                return $o;
            case 'links':
                $o = ['label' => $this->str($item['label'] ?? '', 40, 'label'), 'url' => $this->url($item['url'] ?? null, ProfileDocKeys::URL_SCHEMES)];
                if ($o['url'] === null) {
                    throw new InvalidProfileDoc('link needs a url');
                }

                return $o;
            default:
                throw new InvalidProfileDoc("unknown list $section");
        }

        return ['id' => $id ?? (string) Str::uuid()] + $o;
    }

    public function str(mixed $v, int $max, string $field, bool $multiline = false): string
    {
        if ($v === null) {
            return '';
        }
        if (! is_string($v)) {
            throw new InvalidProfileDoc("$field must be a string");
        }
        if (class_exists(\Normalizer::class)) {
            $n = \Normalizer::normalize($v, \Normalizer::FORM_C);
            $v = $n === false ? $v : $n;
        }
        $v = preg_replace('/<[^>]*>?/u', '', $v) ?? '';           // tags (also a dangling "<script")
        $v = str_replace(['<', '>'], '', $v);
        $v = $multiline
            ? preg_replace('/[^\P{C}\n\t]/u', '', $v)             // keep newlines, drop other control/format chars
            : preg_replace('/\p{C}/u', ' ', $v);
        $v = trim((string) $v);
        if (mb_strlen($v) > $max) {
            throw new InvalidProfileDoc("$field is longer than $max characters");
        }

        return $v;
    }

    private function nullableStr(mixed $v, int $max, string $field): ?string
    {
        $s = $this->str($v, $max, $field);

        return $s === '' ? null : $s;
    }

    private function month(mixed $v, bool $allowPresent): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_string($v) && ($allowPresent && $v === 'present' || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v))) {
            return $v;
        }
        throw new InvalidProfileDoc('date must be YYYY-MM'.($allowPresent ? ' or "present"' : ''));
    }

    /** @param list<string> $schemes */
    private function url(mixed $v, array $schemes): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        $u = $this->str($v, 300, 'url');
        $scheme = strtolower((string) parse_url($u, PHP_URL_SCHEME));
        if ($u === '' || ! in_array($scheme, $schemes, true) || preg_match('/\s/', $u)) {
            throw new InvalidProfileDoc('url scheme must be one of '.implode('|', $schemes));
        }
        if ($scheme === 'https' && ! filter_var($u, FILTER_VALIDATE_URL)) {
            throw new InvalidProfileDoc('url is not valid');
        }

        return $u;
    }
}
