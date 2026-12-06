<?php

namespace App\Models;

use App\Support\I18n;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per (post, locale). The English Post row stays the source of truth
 * (slug, tags, category, links); this holds only the translated text.
 */
class PostTranslation extends Model
{
    protected $fillable = [
        'post_id', 'locale', 'title', 'excerpt', 'content', 'meta_title', 'meta_description',
        'status', 'source_hash', 'translated_by', 'review', 'reviewed_at',
    ];

    protected $casts = [
        'review' => 'array',
        'reviewed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        $flush = fn () => I18n::flush();
        static::saved($flush);
        static::deleted($flush);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public static function hashFor(Post $post): string
    {
        return sha1($post->getRawOriginal('title') . '|' . $post->getRawOriginal('excerpt') . '|' . $post->getRawOriginal('content'));
    }
}
