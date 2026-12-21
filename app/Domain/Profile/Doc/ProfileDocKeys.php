<?php

namespace App\Domain\Profile\Doc;

/** Single source of names for profile data, patch/Change sections, AI schema and API docs (plan 3.8). */
final class ProfileDocKeys
{
    public const SCHEMA_VERSION = 2;

    public const SCALARS = ['name' => 80, 'role' => 120, 'bio' => 1200, 'location' => 80];
    public const LISTS = ['skills' => 40, 'experience' => 20, 'education' => 10, 'projects' => 12, 'languages' => 10, 'links' => 12];
    /** patch/Change sections that are not part of data_json */
    public const META = ['design', 'language'];

    /** patch section => data_json.extras.<family>; set/remove only, whole family object, no path (templates plan 1.4) */
    public const EXTRAS = ['extras_common' => 'common', 'extras_it' => 'it', 'extras_chef' => 'chef'];
    public const EXTRAS_MAX_BYTES = 16384;
    public const DATA_MAX_BYTES = 65536;
    /** values a stored metrics.verified may have (the server alone writes them); `doc` is NOT a source */
    public const METRIC_VERIFIED = ['chat', 'cv', 'user_edit'];
    public const CONTACT_VISIBILITY = ['hidden', 'public'];
    /** Provisional ingredient slugs for the chef family; the final set is decided with the photo collection (P3). */
    public const CHEF_INGREDIENTS = ['tomato', 'lemon', 'pomegranate', 'garlic', 'chili', 'onion', 'carrot', 'parsley', 'dill', 'cumin', 'rice', 'eggplant'];

    public const LANGS = ['uz', 'uz-Cyrl', 'ru', 'en'];
    public const TONES = ['default', 'darker'];
    public const URL_SCHEMES = ['https', 'mailto', 'tel'];

    /** @return list<string> */
    public static function sections(): array
    {
        return [...array_keys(self::SCALARS), ...array_keys(self::LISTS), ...self::META, ...array_keys(self::EXTRAS)];
    }

    public static function isList(string $section): bool
    {
        return isset(self::LISTS[$section]);
    }
}
