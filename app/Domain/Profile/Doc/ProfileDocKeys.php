<?php

namespace App\Domain\Profile\Doc;

/** Single source of names for profile data, patch/Change sections, AI schema and API docs (plan 3.8). */
final class ProfileDocKeys
{
    public const SCHEMA_VERSION = 1;

    public const SCALARS = ['name' => 80, 'role' => 120, 'bio' => 1200, 'location' => 80];
    public const LISTS = ['skills' => 40, 'experience' => 20, 'education' => 10, 'projects' => 12, 'languages' => 10, 'links' => 12];
    /** patch/Change sections that are not part of data_json */
    public const META = ['design', 'language'];

    public const LANGS = ['uz', 'uz-Cyrl', 'ru', 'en'];
    public const TONES = ['default', 'darker'];
    public const URL_SCHEMES = ['https', 'mailto', 'tel'];

    /** @return list<string> */
    public static function sections(): array
    {
        return [...array_keys(self::SCALARS), ...array_keys(self::LISTS), ...self::META];
    }

    public static function isList(string $section): bool
    {
        return isset(self::LISTS[$section]);
    }
}
