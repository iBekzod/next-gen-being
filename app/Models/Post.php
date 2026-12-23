<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Laravel\Scout\Searchable;
use Illuminate\Support\Facades\Cache;

class Post extends Model implements HasMedia
{
    use HasFactory, HasSlug, InteractsWithMedia, Searchable;

    protected $fillable = [
        'title', 'slug', 'excerpt', 'content', 'content_json',
        'featured_image', 'image_attribution', 'gallery', 'status', 'published_at',
        'scheduled_at', 'publish_strategy', 'is_featured', 'featured_at', 'allow_comments', 'is_premium',
        'premium_tier', 'preview_percentage', 'paywall_message',
        'read_time', 'views_count', 'likes_count', 'comments_count',
        'bookmarks_count', 'seo_meta', 'quality_report', 'author_id', 'category_id',
        'series_title', 'series_slug', 'series_part', 'series_total_parts', 'series_description',
        'moderation_status', 'moderated_by', 'moderated_at', 'moderation_notes', 'ai_moderation_check',
        'post_type', 'video_url', 'video_duration', 'video_thumbnail', 'video_captions_url',
        // Content Curation Fields
        'content_source_type', 'content_aggregation_id', 'is_curated', 'source_ids',
        'base_language', 'base_post_id', 'paraphrase_confidence_score',
        'is_fact_verified', 'verification_notes', 'references',
        'noindex', 'noindex_reason',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'scheduled_at' => 'datetime',
        'featured_at' => 'datetime',
        'moderated_at' => 'datetime',
        'is_featured' => 'boolean',
        'allow_comments' => 'boolean',
        'is_premium' => 'boolean',
        'is_curated' => 'boolean',
        'is_fact_verified' => 'boolean',
        'noindex' => 'boolean',
        'gallery' => 'array',
        'seo_meta' => 'array',
        'quality_report' => 'array',
        'image_attribution' => 'array',
        'ai_moderation_check' => 'array',
        'source_ids' => 'array',
        'references' => 'array',
        'paraphrase_confidence_score' => 'float',
    ];

    /** Short daily AI-news roundup (own light gate, see NewsBriefGate). */
    public const TYPE_NEWS_BRIEF = 'news_brief';

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('title')
            ->saveSlugsTo('slug')
            // A published URL must never change because a title was edited:
            // re-saving post 580 on 2026-10-06 silently moved its URL.
            ->doNotGenerateSlugsOnUpdate();
    }

    /**
     * Strip markdown chars and TOC/header noise from a string for display.
     */
    public static function cleanExcerptText(?string $text, int $limit = 200): string
    {
        if (empty($text)) return '';
        $s = $text;
        // Strip HTML tags (anchor tags, etc. embedded in markdown)
        $s = strip_tags($s);
        // Remove code blocks
        $s = preg_replace('/```[\s\S]*?```/', ' ', $s);
        // Remove inline code
        $s = preg_replace('/`[^`]+`/', ' ', $s);
        // Convert [text](url) -> text
        $s = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $s);
        // Convert ![alt](url) -> ''
        $s = preg_replace('/!\[[^\]]*\]\([^)]+\)/', '', $s);
        // Strip blockquote markers, list bullets, headings at line start
        $s = preg_replace('/^\s*[>#\-*+]+\s*/m', '', $s);
        // Strip numbered list items at line start (e.g., "1. ")
        $s = preg_replace('/^\s*\d+\.\s+/m', '', $s);
        // Bold/italic markers
        $s = preg_replace('/\*\*([^*]+)\*\*/', '$1', $s);
        $s = preg_replace('/\*([^*]+)\*/', '$1', $s);
        $s = preg_replace('/__([^_]+)__/', '$1', $s);
        $s = preg_replace('/_([^_]+)_/', '$1', $s);
        // Strip remaining markdown chars
        $s = preg_replace('/[#>*_~|]/', ' ', $s);
        // Collapse whitespace
        $s = preg_replace('/\s+/', ' ', $s);
        $s = trim($s);
        return mb_strimwidth($s, 0, $limit, $limit > 0 ? '…' : '');
    }

    /**
     * Try to extract a clean first prose paragraph from content. Falls back to title.
     */
    public static function extractExcerptFromContent(?string $content, ?string $fallbackTitle = '', int $limit = 200): string
    {
        if (empty($content)) return self::cleanExcerptText($fallbackTitle, $limit);
        // Strip code blocks
        $body = preg_replace('/```[\s\S]*?```/', '', $content);
        $body = strip_tags($body);
        $paragraphs = preg_split('/\n\s*\n/', trim($body));
        foreach ($paragraphs as $p) {
            $p = trim($p);
            if ($p === '') continue;
            // Skip blocks that are clearly TOC entries, headings, or metadata
            // Multiple lines starting with link/list markers -> TOC
            $lines = preg_split('/\n/', $p);
            $linkLineCount = 0;
            foreach ($lines as $line) {
                if (preg_match('/^\s*(?:\d+\.\s*)?\[[^\]]+\]\(#/', $line)) $linkLineCount++;
            }
            if ($linkLineCount >= 2) continue;
            // Skip if starts with #, |, *Estimated, *Skill, *Last, etc.
            if (preg_match('/^(#|\||---|\*Estimated|\*Skill|\*Last|\*Read|>)/', $p)) continue;
            // Skip if it's mostly markdown metadata (contains | bars or bold-only metadata)
            if (preg_match('/^\*\*[^*]+:\*\*/', $p)) continue;
            // Skip metadata blocks (read time / skill / last updated / view repository)
            if (preg_match('/(Read time|Reading time|Estimated Reading|Skill Level|Last Updated|View Repository)/i', $p) && mb_strlen($p) < 400) continue;
            // Skip paragraphs with > 2 pipe separators (metadata bar pattern)
            if (substr_count($p, '|') >= 2) continue;
            // Skip if it's mostly a single horizontal rule or separator
            if (preg_match('/^[\-=*_\s]+$/', $p)) continue;
            // Skip if very short
            $clean = self::cleanExcerptText($p, $limit);
            if (mb_strlen($clean) < 40) continue;
            return $clean;
        }
        return self::cleanExcerptText($fallbackTitle ?: substr($content, 0, $limit), $limit);
    }

    /**
     * Accessor: clean excerpt for use in cards. Strips markdown from the stored excerpt,
     * or regenerates from content if the stored excerpt is missing/garbage.
     */
    public function getCleanExcerptAttribute(): string
    {
        $stored = $this->excerpt ?? '';
        // Detect garbage excerpts: TOC entries, raw markdown blockquote, mostly markdown syntax
        $isGarbage =
            preg_match('/^\s*\d+\.\s*\[[^\]]+\]\(#/', $stored) ||
            preg_match('/^\s*>/', $stored) ||
            preg_match('/^\s*\*\*[^*]+\*\*\s*\|/', $stored) ||
            preg_match('/^\s*\[[^\]]+\]\(#/', $stored) ||
            mb_strlen(trim($stored)) < 30;
        if ($isGarbage) {
            return self::extractExcerptFromContent($this->content, $this->title, 200);
        }
        return self::cleanExcerptText($stored, 200);
    }

    /** Memoized markdown render with heading IDs + table of contents */
    private ?array $renderedCache = null;
    private function renderContentInternal(): array
    {
        if ($this->renderedCache !== null) return $this->renderedCache;
        $html = \Illuminate\Support\Str::markdown($this->content ?? '');
        $toc = [];
        $usedSlugs = [];
        $html = preg_replace_callback(
            '/<(h[2-4])>(.+?)<\/\1>/i',
            function ($m) use (&$toc, &$usedSlugs) {
                $level = (int) substr($m[1], 1);
                $text = trim(strip_tags($m[2]));
                $base = \Illuminate\Support\Str::slug($text) ?: 'section';
                $slug = $base;
                $n = 2;
                while (isset($usedSlugs[$slug])) {
                    $slug = $base . '-' . $n++;
                }
                $usedSlugs[$slug] = true;
                $toc[] = ['level' => $level, 'text' => $text, 'slug' => $slug];
                return '<' . $m[1] . ' id="' . $slug . '">' . $m[2] . '</' . $m[1] . '>';
            },
            $html
        );
        // Partner links (/go/<slug>) must be marked sponsored for search engines
        // and open in a new tab; the redirect itself is logged by GoController.
        $html = preg_replace(
            '#<a href="((?:https?://[^/"]+)?/go/[a-z0-9-]+[^"]*)"#i',
            '<a href="$1" rel="sponsored nofollow noopener" target="_blank"',
            $html
        );
        // /ru and /uz: absolute links to our own posts / disclosure page point
        // at the same language when that page exists (url() applies the prefix
        // rules); /go/ links are left exactly as written.
        if (\App\Support\I18n::active()) {
            $html = preg_replace_callback(
                '#<a href="https?://(?:www\.)?nextgenbeing\.com(/(?:posts/[^/"\#?]+|affiliate-disclosure))"#i',
                fn ($m) => '<a href="' . url($m[1]) . '"',
                $html
            );
        }
        return $this->renderedCache = ['html' => $html, 'toc' => $toc];
    }

    // --- /ru and /uz overlay (task #837) -----------------------------------
    // While a localized page is served (I18n::active()), reading these three
    // fields returns the published translation when one exists. Writes and
    // getRawOriginal() are untouched, so saving a model never persists text
    // in the wrong language.
    public function getTitleAttribute($value)
    {
        return \App\Support\I18n::field($this, 'title') ?? $value;
    }

    public function getExcerptAttribute($value)
    {
        return \App\Support\I18n::field($this, 'excerpt') ?? $value;
    }

    public function getContentAttribute($value)
    {
        return \App\Support\I18n::field($this, 'content') ?? $value;
    }

    public function translations()
    {
        return $this->hasMany(PostTranslation::class);
    }

    public function getRenderedContentAttribute(): string
    {
        return $this->renderContentInternal()['html'];
    }

    public function getTableOfContentsAttribute(): array
    {
        return $this->renderContentInternal()['toc'];
    }

    /** Related posts: same affiliate cluster first, then shared tags (see RelatedPosts). */
    public function getRelatedPostsAttribute()
    {
        return app(\App\Services\Content\RelatedPosts::class)->ranked($this, 6)->take(3)->values();
    }

    /** HowTo schema steps for tutorial posts (uses H2s as steps) */
    public function getHowToStepsAttribute(): array
    {
        $toc = $this->table_of_contents;
        return collect($toc)
            ->where('level', 2)
            ->take(15)
            ->values()
            ->map(fn($h, $i) => [
                '@type' => 'HowToStep',
                'position' => $i + 1,
                'name' => $h['text'],
                'url' => route('posts.show', $this->slug) . '#' . $h['slug'],
            ])
            ->toArray();
    }

    // Accessors
    public function getFeaturedImageAttribute($value)
    {
        if (empty($value)) {
            return null;
        }

        // If it's an Unsplash URL, add quality parameters for sharp images
        if (str_contains($value, 'unsplash.com')) {
            $separator = str_contains($value, '?') ? '&' : '?';
            return $value . $separator . 'w=1200&h=630&fit=crop&q=85&auto=format';
        }

        // If it's a Pexels URL
        if (str_contains($value, 'pexels.com')) {
            $separator = str_contains($value, '?') ? '&' : '?';
            return $value . $separator . 'auto=compress&cs=tinysrgb&w=1200&h=630';
        }

        return $value;
    }

    // Relationships
    public function author()
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'post_tags');
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function approvedComments()
    {
        return $this->comments()->approved();
    }

    public function moderator()
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    public function interactions()
    {
        return $this->morphMany(UserInteraction::class, 'interactable');
    }

    public function likes()
    {
        return $this->interactions()->where('type', 'like');
    }

    public function bookmarks()
    {
        return $this->interactions()->where('type', 'bookmark');
    }

    public function views()
    {
        return $this->interactions()->where('type', 'view');
    }

    public function socialShares()
    {
        return $this->hasMany(SocialShare::class);
    }

    public function contentViews()
    {
        return $this->hasMany(ContentView::class);
    }

    public function paywallInteractions()
    {
        return $this->hasMany(PaywallInteraction::class);
    }

    // Series relationships
    public function seriesPosts()
    {
        return $this->hasMany(Post::class, 'series_slug', 'series_slug')
            ->orderBy('series_part');
    }

    public function nextInSeries()
    {
        if (!$this->series_slug) {
            return null;
        }

        return Post::published()
            ->where('series_slug', $this->series_slug)
            ->where('series_part', $this->series_part + 1)
            ->first();
    }

    public function previousInSeries()
    {
        if (!$this->series_slug) {
            return null;
        }

        return Post::published()
            ->where('series_slug', $this->series_slug)
            ->where('series_part', $this->series_part - 1)
            ->first();
    }

    public function isPartOfSeries(): bool
    {
        return !empty($this->series_slug);
    }

    public function getSeriesProgress(): ?int
    {
        if (!$this->isPartOfSeries() || !$this->series_total_parts) {
            return null;
        }

        return round(($this->series_part / $this->series_total_parts) * 100);
    }
    // Scopes
    public function scopePublished($query)
    {
        return $query->where('status', 'published')
                    ->where('published_at', '<=', now());
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeRecentlyFeatured($query)
    {
        $durationDays = config('content.featured_posts.featured_duration_days', 30);
        return $query->where('is_featured', true)
                     ->where('featured_at', '>', now()->subDays($durationDays))
                     ->orderBy('featured_at', 'desc');
    }

    public function scopePremium($query)
    {
        return $query->where('is_premium', true);
    }

    public function scopeFree($query)
    {
        return $query->where('is_premium', false);
    }

    public function scopeByCategory($query, $categorySlug)
    {
        return $query->whereHas('category', fn($q) => $q->where('slug', $categorySlug));
    }

    public function scopeInSeries($query, $seriesSlug)
    {
        return $query->where('series_slug', $seriesSlug)->orderBy('series_part');
    }

    public function scopeByTag($query, $tagSlug)
    {
        return $query->whereHas('tags', fn($q) => $q->where('slug', $tagSlug));
    }

    public function scopeByAuthor($query, $authorId)
    {
        return $query->where('author_id', $authorId);
    }

    public function scopePopular($query)
    {
        return $query->orderByDesc('views_count')
                    ->orderByDesc('likes_count');
    }

    public function scopeRecent($query)
    {
        return $query->orderByDesc('published_at');
    }

    // Moderation scopes
    public function scopePendingModeration($query)
    {
        return $query->where('moderation_status', 'pending');
    }

    public function scopeModeratedApproved($query)
    {
        return $query->where('moderation_status', 'approved');
    }

    public function scopeModeratedRejected($query)
    {
        return $query->where('moderation_status', 'rejected');
    }

    // Methods
    public function isPublished(): bool
    {
        return $this->status === 'published' &&
               $this->published_at &&
               $this->published_at->isPast();
    }

    // Moderation methods
    public function isPendingModeration(): bool
    {
        return $this->moderation_status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->moderation_status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->moderation_status === 'rejected';
    }

    public function approve(User $moderator, ?string $notes = null): bool
    {
        $this->moderation_status = 'approved';
        $this->moderated_by = $moderator->id;
        $this->moderated_at = now();
        $this->moderation_notes = $notes;

        return $this->save();
    }

    public function reject(User $moderator, string $reason): bool
    {
        $this->moderation_status = 'rejected';
        $this->moderated_by = $moderator->id;
        $this->moderated_at = now();
        $this->moderation_notes = $reason;
        $this->status = 'draft'; // Move back to draft

        return $this->save();
    }

    public function canBeViewedBy(?User $user): bool
    {
        if (!$this->isPublished()) {
            return false;
        }

        if (!$this->is_premium) {
            return true;
        }

        if (!$user) {
            return false;
        }

        return $this->userHasRequiredTier($user);
    }

    /**
     * Get the preview content for non-premium users (30% by default)
     */
    public function getPreviewContent(): string
    {
        if (!$this->is_premium) {
            return $this->content;
        }

        $percentage = $this->preview_percentage ?? 30;
        $content = strip_tags($this->content, '<p><br><h1><h2><h3><h4><h5><h6><strong><em><ul><ol><li><a><blockquote><code><pre>');

        // Calculate character count for preview
        $totalLength = strlen($content);
        $previewLength = (int) ($totalLength * ($percentage / 100));

        // Try to break at a sentence or paragraph
        $preview = substr($content, 0, $previewLength);

        // Find the last sentence ending
        $lastPeriod = max(
            strrpos($preview, '.'),
            strrpos($preview, '!'),
            strrpos($preview, '?'),
            strrpos($preview, '</p>')
        );

        if ($lastPeriod !== false && $lastPeriod > ($previewLength * 0.8)) {
            $preview = substr($content, 0, $lastPeriod + 1);
        }

        return $preview;
    }

    /**
     * Check if user should see the paywall
     */
    public function shouldShowPaywall(?User $user): bool
    {
        return $this->is_premium && !$this->canBeViewedBy($user);
    }

    /**
     * Get the paywall message
     */
    public function getPaywallMessage(): string
    {
        return $this->paywall_message ?? 'This is premium content. Subscribe to read the full article and unlock all premium features.';
    }

    public function userHasRequiredTier(?User $user): bool
    {
        if (!$user || (!$user->subscribed() && !$user->onTrial())) {
            return false;
        }

        if ($this->premium_tier === null) {
            return true;
        }

        $userTier = $user->getSubscriptionTier();
        if (!$userTier) {
            return false;
        }

        $tierHierarchy = ['basic' => 1, 'pro' => 2, 'team' => 3];
        $userLevel = $tierHierarchy[$userTier] ?? 0;
        $requiredLevel = $tierHierarchy[$this->premium_tier] ?? 0;

        return $userLevel >= $requiredLevel;
    }

    public function getTierDisplayName(): string
    {
        return match($this->premium_tier) {
            'basic' => 'Basic',
            'pro' => 'Pro',
            'team' => 'Team',
            default => 'Premium',
        };
    }

    public function getMinimumTierPrice(): string
    {
        return match($this->premium_tier) {
            'basic' => '$9.99',
            'pro' => '$19.99',
            'team' => '$49.99',
            default => '$9.99',
        };
    }

    public function recordView(?User $user = null): void
    {
        $request = request();
        $ua = (string) $request->userAgent();

        // 1. Bot filter
        if (preg_match('/(bot|crawler|spider|preview|scrape|pingdom|curl|wget|httpie|monitor|headless|lighthouse|axios)/i', $ua)) {
            return;
        }

        // 2. Skip the author's own visits
        if ($user && $user->id === $this->author_id) {
            return;
        }

        // 3. Dedup: same user OR same session/IP within 6 hours
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;
        $ip = $request->ip();
        $dedupWindow = now()->subHours(6);

        $recentlyViewed = ContentView::where('post_id', $this->id)
            ->where('viewed_at', '>=', $dedupWindow)
            ->where(function ($q) use ($user, $sessionId, $ip) {
                if ($user) {
                    $q->where('user_id', $user->id);
                } else {
                    $q->where(function ($qq) use ($sessionId, $ip) {
                        if ($sessionId) $qq->where('session_id', $sessionId);
                        $qq->orWhere('ip_address', $ip);
                    });
                }
            })
            ->exists();

        if ($recentlyViewed) {
            return;
        }

        // 4. Record detailed view
        ContentView::create([
            'user_id'            => $user?->id,
            'post_id'            => $this->id,
            'session_id'         => $sessionId,
            'ip_address'         => $ip,
            'user_agent'         => mb_substr($ua, 0, 500),
            'is_premium_content' => (bool) $this->is_premium,
            'referrer'           => mb_substr((string) $request->headers->get('referer'), 0, 250),
            'viewed_at'          => now(),
        ]);

        // 5. Lightweight legacy interaction row (for logged-in users only)
        if ($user) {
            $this->interactions()->updateOrCreate(
                ['user_id' => $user->id, 'type' => 'view'],
                ['created_at' => now()]
            );
        }

        // 6. Increment the cached counter that powers the UI
        $this->increment('views_count');

        // 7. Fire-and-forget: evaluate this user's achievements (5-min internal cache prevents spam)
        if ($user) {
            try { app(\App\Services\AchievementService::class)->evaluateAll($user); }
            catch (\Throwable $e) { \Log::warning('Achievement eval failed: ' . $e->getMessage()); }
        }
    }

    public function calculateReadTime(): int
    {
        if (empty($this->content)) {
            return 1;
        }

        $content = $this->content;

        // Images add focused attention time (separate from word pace)
        $imageCount = preg_match_all('/!\[[^\]]*\]\([^)]+\)/', $content);

        // Strip markdown structure for word count.
        // Code blocks: keep the words inside (variable names, comments) but at half weight,
        // because readers skim them - we represent this by counting them once but at the
        // overall WPM pace, which is calibrated for mixed tech content.
        $stripped = preg_replace('/```[\\s\\S]*?```/', ' ', $content);
        $stripped = preg_replace('/`[^`]+`/', ' code ', $stripped);
        $stripped = preg_replace('/!\[[^\]]*\]\([^)]+\)/', ' ', $stripped);
        $stripped = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $stripped);
        $stripped = preg_replace('/[#*_>~|]+/', ' ', $stripped);
        $stripped = preg_replace('/\s+/', ' ', $stripped);

        $proseWords = str_word_count($stripped);

        // Code line count: each line adds a small fixed scan time.
        $codeLineCount = 0;
        if (preg_match_all('/```[\\s\\S]*?```/', $content, $codeBlocks)) {
            foreach ($codeBlocks[0] as $block) {
                $codeLineCount += max(0, substr_count($block, "\n") - 1);
            }
        }

        // Pace model:
        //   - Prose at 240 wpm (skilled tech reader)
        //   - Code: 1 second per line (skim)
        //   - Images: 8 seconds each
        $seconds = ($proseWords / 240) * 60
                 + $codeLineCount * 1.0
                 + $imageCount * 8;

        return max(1, (int) ceil($seconds / 60));
    }

    protected static function boot()
    {
        parent::boot();

        static::saving(function ($post) {
            // Always recalculate when content changes, so length stays accurate
            // after Pass-2 expansion or auto-continuation
            if ($post->isDirty('content') || !$post->read_time) {
                $post->read_time = $post->calculateReadTime();
            }
        });

        // Publish gate (#1204): a post without a featured image must not go live.
        // Try auto image (Stability/Unsplash); if that fails, keep it as a draft.
        static::saving(function ($post) {
            if ($post->status !== 'published' || filled($post->featured_image)) {
                return;
            }
            if (!$post->isDirty('status') && !$post->isDirty('featured_image') && $post->exists) {
                // Already-published legacy post being edited for other reasons: don't block.
                return;
            }
            try {
                $topic = $post->category?->name ?? (string) $post->title;
                $img = app(\App\Services\ImageGenerationService::class)
                    ->generateFeaturedImage((string) $post->title, $topic);
            } catch (\Throwable $e) {
                $img = null;
                \Illuminate\Support\Facades\Log::error('Publish gate: image fetch failed', ['error' => $e->getMessage()]);
            }
            if (!empty($img['url'])) {
                $post->featured_image = $img['url'];
                if (!empty($img['attribution'])) {
                    $post->image_attribution = $img['attribution'];
                }
                return;
            }
            \Illuminate\Support\Facades\Log::warning('Publish gate: no featured image, reverting to draft', [
                'post_id' => $post->id, 'title' => $post->title,
            ]);
            $post->status = 'draft';
            $post->published_at = null;
        });

        static::saved(function ($post) {
            Cache::forget('seo:sitemap.xml');
            // The English text changed after it was translated: hide the ru/uz
            // versions (they would show outdated prices/claims) until retranslated.
            if ($post->wasChanged(['title', 'excerpt', 'content'])) {
                $n = \App\Models\PostTranslation::where('post_id', $post->id)
                    ->where('status', 'published')
                    ->where('source_hash', '!=', \App\Models\PostTranslation::hashFor($post))
                    ->update(['status' => 'stale']);
                if ($n) {
                    \App\Support\I18n::flush();
                }
            }
        });

        static::deleted(function () {
            Cache::forget('seo:sitemap.xml');
        });
    }

    // Search
    public function toSearchableArray()
    {
        return [
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'content' => strip_tags($this->content ?? ''),
            'category' => $this->category?->name ?? '',
            'tags' => $this->tags->pluck('name')->join(' '),
            'author' => $this->author?->name ?? '',
        ];
    }

    // Social Media & Video Relationships
    public function socialMediaPosts()
    {
        return $this->hasMany(SocialMediaPost::class);
    }

    public function videoGenerations()
    {
        return $this->hasMany(VideoGeneration::class);
    }

    // Collaboration Relationships
    public function collaborators()
    {
        return $this->hasMany(PostCollaborator::class);
    }

    public function activeCollaborators()
    {
        return $this->collaborators()->active();
    }

    public function collaboratorInvitations()
    {
        return $this->hasMany(CollaborationInvitation::class);
    }

    public function collaborationComments()
    {
        return $this->hasMany(CollaborationComment::class);
    }

    public function versions()
    {
        return $this->hasMany(PostVersion::class);
    }

    public function collaborationActivities()
    {
        return $this->hasMany(CollaborationActivity::class);
    }

    // Video Helper Methods
    public function isArticle(): bool
    {
        return $this->post_type === 'article';
    }

    public function isVisualStory(): bool
    {
        return $this->post_type === 'visual_story';
    }

    public function isVideoBlog(): bool
    {
        return $this->post_type === 'video_blog';
    }

    public function hasVideo(): bool
    {
        return !empty($this->video_url);
    }

    public function getFormattedVideoDuration(): ?string
    {
        if (!$this->video_duration) {
            return null;
        }

        $minutes = floor($this->video_duration / 60);
        $seconds = $this->video_duration % 60;

        if ($minutes > 0) {
            return sprintf('%d:%02d', $minutes, $seconds);
        }

        return "{$seconds}s";
    }

    public function hasBeenPublishedToSocialMedia(): bool
    {
        return $this->socialMediaPosts()->published()->exists();
    }

    public function getPublishedPlatforms(): array
    {
        return $this->socialMediaPosts()
                    ->published()
                    ->pluck('platform')
                    ->unique()
                    ->toArray();
    }

    public function hasVideoGeneration(): bool
    {
        return $this->videoGenerations()->completed()->exists();
    }

    public function getLatestVideo(?string $type = null)
    {
        $query = $this->videoGenerations()->completed();

        if ($type) {
            $query->where('video_type', $type);
        }

        return $query->latest()->first();
    }

    // Scopes
    public function scopeArticles($query)
    {
        return $query->where('post_type', 'article');
    }

    public function scopeVisualStories($query)
    {
        return $query->where('post_type', 'visual_story');
    }

    public function scopeVideoBlogs($query)
    {
        return $query->where('post_type', 'video_blog');
    }

    // Collaboration Helper Methods
    public function isCollaborative(): bool
    {
        return $this->activeCollaborators()->count() > 0;
    }

    public function addCollaborator(User $user, string $role = 'editor'): PostCollaborator
    {
        $collaborator = PostCollaborator::create([
            'post_id' => $this->id,
            'user_id' => $user->id,
            'role' => $role,
        ]);

        CollaborationActivity::logActivity(
            $this,
            auth()->user() ?? $user,
            'role_changed',
            "{$user->name} added as {$role}"
        );

        return $collaborator;
    }

    public function getCollaborator(User $user): ?PostCollaborator
    {
        return $this->collaborators()->where('user_id', $user->id)->first();
    }

    public function hasCollaborator(User $user): bool
    {
        return $this->activeCollaborators()
            ->where('user_id', $user->id)
            ->exists();
    }

    public function canBeEditedBy(User $user): bool
    {
        if ($this->author_id === $user->id) {
            return true;
        }

        $collaborator = $this->getCollaborator($user);
        return $collaborator && $collaborator->isActive() && $collaborator->hasPermission('edit');
    }

    public function canBeReviewedBy(User $user): bool
    {
        if ($this->author_id === $user->id) {
            return true;
        }

        $collaborator = $this->getCollaborator($user);
        return $collaborator && $collaborator->isActive() && $collaborator->hasPermission('review');
    }

    public function getCollaborators()
    {
        return $this->activeCollaborators()->with('user')->get();
    }

    public function recordVersion(User $user, string $changeType = 'manual_save', ?string $summary = null): PostVersion
    {
        return PostVersion::create([
            'post_id' => $this->id,
            'edited_by' => $user->id,
            'title' => $this->title,
            'content' => $this->content,
            'content_json' => $this->content_json,
            'change_type' => $changeType,
            'change_summary' => $summary,
            'created_at' => now(),
        ]);
    }

    public function getLatestVersion(): ?PostVersion
    {
        return $this->versions()->latest()->first();
    }

    // Reader Tracking Relationships
    public function activeReaders()
    {
        return $this->hasMany(ActiveReader::class);
    }

    public function readerLocations()
    {
        return $this->hasMany(ReaderLocation::class);
    }

    public function readerAnalytics()
    {
        return $this->hasMany(ReaderAnalytics::class);
    }

    // Reader Tracking Helper Methods
    public function getLiveReaderCount(): int
    {
        $readerTrackingService = app(\App\Services\ReaderTrackingService::class);
        return $readerTrackingService->getActiveReaderCount($this->id);
    }

    public function getReaderBreakdown(): array
    {
        $readerTrackingService = app(\App\Services\ReaderTrackingService::class);
        return $readerTrackingService->getReaderBreakdown($this->id);
    }

    public function getTopCountries(int $limit = 5): array
    {
        $readerTrackingService = app(\App\Services\ReaderTrackingService::class);
        return $readerTrackingService->getTopCountries($this->id, $limit);
    }

    // Curated Content Relationships
    public function contentAggregation()
    {
        return $this->belongsTo(ContentAggregation::class, 'content_aggregation_id');
    }

    public function sourceReferences()
    {
        return $this->hasMany(SourceReference::class);
    }

    public function basePost()
    {
        return $this->belongsTo(Post::class, 'base_post_id');
    }

    public function translatedVersions()
    {
        return $this->hasMany(Post::class, 'base_post_id');
    }

    // Curated Content Scopes
    public function scopeCurated($query)
    {
        return $query->where('is_curated', true);
    }

    public function scopeOriginal($query)
    {
        return $query->where('is_curated', false);
    }

    public function scopeBySourceType($query, $type)
    {
        return $query->where('content_source_type', $type);
    }

    public function scopeWithSources($query)
    {
        return $query->curated()
            ->with('contentAggregation', 'sourceReferences');
    }

    // Curated Content Helper Methods
    public function isCurated(): bool
    {
        return $this->is_curated === true;
    }

    public function getSourceCount(): int
    {
        if (!$this->source_ids) {
            return 0;
        }

        return is_array($this->source_ids) ? count($this->source_ids) : 0;
    }

    public function getSourceNames(): array
    {
        if (!$this->source_ids) {
            return [];
        }

        return ContentSource::whereIn('id', $this->source_ids)
            ->pluck('name')
            ->toArray();
    }

    public function getReferenceCount(): int
    {
        return $this->sourceReferences()->count();
    }

    public function getParaphraseConfidencePercent(): ?int
    {
        if (!$this->paraphrase_confidence_score) {
            return null;
        }

        return (int) ($this->paraphrase_confidence_score * 100);
    }

    public function isFactVerified(): bool
    {
        return $this->is_fact_verified === true;
    }

    public function markAsFactVerified(?string $notes = null): void
    {
        $this->update([
            'is_fact_verified' => true,
            'verification_notes' => $notes,
        ]);
    }

    public function getLanguageLabel(): string
    {
        return match($this->base_language) {
            'es' => 'Español',
            'fr' => 'Français',
            'de' => 'Deutsch',
            'zh' => '中文',
            'pt' => 'Português',
            'it' => 'Italiano',
            'ja' => '日本語',
            'ru' => 'Русский',
            default => 'English',
        };
    }

    public function isTranslation(): bool
    {
        return $this->base_post_id !== null;
    }

    public function getBaseLanguagePost(): ?Post
    {
        if ($this->isTranslation()) {
            return $this->basePost;
        }

        return $this;
    }

    // SEO Meta Helpers
    /**
     * Get SEO meta title. Falls back to post title if not set.
     * Structure: 'meta_title', 'description', 'keywords', 'focus_keyword', 'canonical'
     */
    public function getSeoTitle(): string
    {
        return \App\Support\I18n::field($this, 'meta_title')
            ?? ($this->seo_meta['meta_title'] ?? $this->title);
    }

    public function getSeoDescription(): string
    {
        return \App\Support\I18n::field($this, 'meta_description')
            ?? ($this->seo_meta['description'] ?? $this->excerpt);
    }

    public function getSeoKeywords(): string
    {
        return $this->seo_meta['keywords'] ?? $this->tags->pluck('name')->join(', ');
    }

    public function getSeoFocusKeyword(): ?string
    {
        return $this->seo_meta['focus_keyword'] ?? null;
    }

    public function setSeoMeta(array $meta): void
    {
        $this->seo_meta = array_merge($this->seo_meta ?? [], $meta);
    }
}


