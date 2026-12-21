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

    public function validate(array $doc): array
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

        return $out;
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
