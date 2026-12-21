<?php

namespace App\Domain\Profile\Doc;

use App\Domain\Profile\Templates\TemplateRegistry;

final class ProfileDoc
{
    public static function empty(): array
    {
        return [
            'name' => '', 'role' => '', 'bio' => '', 'location' => '',
            'skills' => [], 'experience' => [], 'education' => [], 'projects' => [], 'languages' => [], 'links' => [],
            'contacts' => ['email' => null, 'phone' => null, 'telegram' => null],
            'extras' => ['common' => [], 'it' => [], 'chef' => []],
        ];
    }

    /** Stored data_json may be null/partial (new profile, schema v1): always hand clients the full shape. */
    public static function normalize(?array $stored): array
    {
        $doc = array_replace(self::empty(), $stored ?? []);
        $ex = is_array($doc['extras'] ?? null) ? $doc['extras'] : [];
        $doc['extras'] = [];
        foreach (ProfileDocKeys::EXTRAS as $family) {
            $doc['extras'][$family] = is_array($ex[$family] ?? null) ? $ex[$family] : [];
        }

        return $doc;
    }

    /** JSON shape: empty extras families must serialise as `{}` (an empty PHP array would become `[]`). */
    public static function forJson(array $doc): array
    {
        foreach (ProfileDocKeys::EXTRAS as $family) {
            if (($doc['extras'][$family] ?? []) === []) {
                $doc['extras'][$family] = (object) [];
            }
        }

        return $doc;
    }

    /**
     * Whitelist of the theme. `template`: a registry id or null (= plain). `privacy` falls back to the safe values
     * (contacts hidden, no indexing) for anything that is not exactly allowed.
     */
    public static function theme(?array $stored): array
    {
        $p = is_array($stored['privacy'] ?? null) ? $stored['privacy'] : [];
        $tpl = $stored['template'] ?? null;

        return [
            'tone' => in_array($stored['tone'] ?? null, ProfileDocKeys::TONES, true) ? $stored['tone'] : 'default',
            'accent' => is_string($stored['accent'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $stored['accent']) ? strtolower($stored['accent']) : null,
            'template' => is_string($tpl) && $tpl !== '' && mb_strlen($tpl) <= 40 ? $tpl : null,
            'privacy' => [
                'contact_visibility' => ($p['contact_visibility'] ?? null) === 'public' ? 'public' : 'hidden',
                'index_allowed' => ($p['index_allowed'] ?? null) === true,
            ],
        ];
    }

    /** The template to render with: unknown/hidden ids (old snapshots) fall back to plain. */
    public static function templateId(?array $storedTheme): string
    {
        return TemplateRegistry::resolve(self::theme($storedTheme)['template']);
    }
}
