<?php

namespace App\Support;

use App\Models\Post;
use App\Models\PostTranslation;
use Illuminate\Support\Facades\Cache;

/**
 * Locale helper for the /ru and /uz sections (task #837).
 *
 * English = unprefixed URLs. The active locale is set per request by
 * App\Http\Middleware\DetectLocale from the URL prefix; it is never persisted
 * (no cookie, no Accept-Language redirect), so every URL has exactly one
 * language.
 */
class I18n
{
    private static array $content = [];

    public static function locales(): array
    {
        return config('i18n.locales');
    }

    public static function default(): string
    {
        return config('i18n.default', 'en');
    }

    public static function current(): string
    {
        return app()->getLocale();
    }

    /** True while serving /ru or /uz (overlay of translated fields is on). */
    public static function active(): bool
    {
        return self::current() !== self::default() && isset(self::locales()[self::current()]);
    }

    public static function isLocalizablePath(string $path): bool
    {
        $path = '/' . trim($path, '/');

        return (bool) preg_match(config('i18n.localizable'), $path);
    }

    public static function isIndexablePath(string $path): bool
    {
        return (bool) preg_match(config('i18n.indexable'), '/' . trim($path, '/'));
    }

    /** Default robots value for a page in the current language (pages may override it). */
    public static function defaultRobots(string $path): string
    {
        return self::active() && ! self::isIndexablePath($path) ? 'noindex, follow' : 'index, follow';
    }

    /** '' for English, '/ru' or '/uz' otherwise. */
    public static function prefix(?string $locale = null): string
    {
        $locale ??= self::current();

        return $locale === self::default() ? '' : '/' . $locale;
    }

    /** Absolute URL of an unprefixed localizable path in a given locale (home has no trailing slash). */
    public static function urlFor(string $path, string $locale): string
    {
        $path = '/' . trim($path, '/');
        $path = $path === '/' ? '' : $path;

        return rtrim(config('app.url'), '/') . self::prefix($locale) . $path;
    }

    /**
     * Add the language prefix to an app path (with optional ?query/#fragment)
     * when that page exists in the locale. Called by the URL generator.
     */
    public static function localizePath(string $path, string $locale): string
    {
        if ($locale === self::default() || ! isset(self::locales()[$locale])) {
            return $path;
        }
        $tail = '';
        $pos = strcspn($path, '?#');
        if ($pos < strlen($path)) {
            $tail = substr($path, $pos);
            $path = substr($path, 0, $pos);
        }
        if (! self::isLocalizablePath($path)) {
            return $path . $tail;
        }
        if (preg_match('#^/posts/([^/]+)$#', $path, $m) && ! self::hasTranslatedSlug($m[1], $locale)) {
            return $path . $tail; // no translation yet: link to the English page
        }

        return '/' . $locale . ($path === '/' ? '' : $path) . $tail;
    }

    // --- translation lookup -------------------------------------------------

    /** post_id => [title, excerpt, meta_title, meta_description] for published translations. */
    public static function meta(string $locale): array
    {
        return Cache::remember("i18n:meta:$locale", 600, function () use ($locale) {
            return PostTranslation::where('locale', $locale)
                ->where('status', 'published')
                ->get(['post_id', 'title', 'excerpt', 'meta_title', 'meta_description'])
                ->keyBy('post_id')
                ->map(fn ($t) => $t->only(['title', 'excerpt', 'meta_title', 'meta_description']))
                ->all();
        });
    }

    /** @return string[] slugs of published posts that have a published translation. */
    public static function translatedSlugs(string $locale): array
    {
        return Cache::remember("i18n:slugs:$locale", 600, function () use ($locale) {
            $ids = array_keys(self::meta($locale));

            return $ids ? Post::whereIn('id', $ids)->where('status', 'published')->pluck('slug')->all() : [];
        });
    }

    public static function hasTranslatedSlug(string $slug, string $locale): bool
    {
        return in_array($slug, self::translatedSlugs($locale), true);
    }

    /** Locales (besides English) in which the post is available. */
    public static function localesForPost(Post $post): array
    {
        $out = [];
        foreach (array_keys(self::locales()) as $locale) {
            if ($locale !== self::default() && isset(self::meta($locale)[$post->id])) {
                $out[] = $locale;
            }
        }

        return $out;
    }

    /** Translated field for the active locale, or null. $field: title|excerpt|content|meta_title|meta_description */
    public static function field(Post $post, string $field): ?string
    {
        if (! self::active() || ! $post->exists) {
            return null;
        }
        $locale = self::current();
        if ($field === 'content') {
            $key = $locale . ':' . $post->id;
            if (! array_key_exists($key, self::$content)) {
                self::$content[$key] = PostTranslation::where('post_id', $post->id)
                    ->where('locale', $locale)->where('status', 'published')->value('content');
            }

            return self::$content[$key];
        }
        $value = self::meta($locale)[$post->id][$field] ?? null;

        return $value !== null && $value !== '' ? $value : null;
    }

    public static function flush(): void
    {
        foreach (array_keys(self::locales()) as $l) {
            Cache::forget("i18n:meta:$l");
            Cache::forget("i18n:slugs:$l");
        }
        self::$content = [];
    }

    // --- hreflang -----------------------------------------------------------

    /**
     * hreflang alternates for a page: [locale => absolute URL]. Empty when the
     * page exists in one language only. $path is the unprefixed path.
     */
    public static function alternates(string $path, ?Post $post = null): array
    {
        if (! self::isIndexablePath($path)) {
            return [];
        }
        $locales = array_keys(self::locales());
        if ($post) {
            $have = self::localesForPost($post);
            $locales = array_values(array_filter($locales, fn ($l) => $l === self::default() || in_array($l, $have, true)));
        }
        if (count($locales) < 2) {
            return [];
        }
        $out = [];
        foreach ($locales as $l) {
            $out[$l] = self::urlFor($path, $l);
        }

        return $out;
    }

    /**
     * Language switcher targets: [locale => ['url' => ..., 'exact' => bool]].
     * 'exact' is false when the same page does not exist in that language and
     * the link falls back to that language's article library (or home).
     */
    public static function switchUrls(string $path, string $query = '', ?Post $post = null): array
    {
        $localizable = self::isLocalizablePath($path);
        $have = $post ? self::localesForPost($post) : null;
        $out = [];
        foreach (array_keys(self::locales()) as $l) {
            if (! $localizable) {
                $out[$l] = ['url' => self::urlFor('/', $l), 'exact' => false];
            } elseif ($post && $l !== self::default() && ! in_array($l, $have, true)) {
                $out[$l] = ['url' => self::urlFor('/posts', $l), 'exact' => false];
            } else {
                $out[$l] = ['url' => self::urlFor($path, $l) . ($query !== '' ? '?' . $query : ''), 'exact' => true];
            }
        }

        return $out;
    }
}
