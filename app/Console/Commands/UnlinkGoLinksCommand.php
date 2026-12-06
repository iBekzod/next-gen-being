<?php

namespace App\Console\Commands;

use App\Models\Post;
use Illuminate\Console\Command;

/**
 * Turns [text](.../go/<slug>) markdown links into plain text for programs that
 * pay nothing (no referral URL), so readers are not sent out through a
 * link that earns $0. Only touches the given post ids and slugs.
 */
class UnlinkGoLinksCommand extends Command
{
    protected $signature = 'posts:unlink-go
        {--post=* : Post ids (required)}
        {--slug=* : /go/ slugs to unlink (required)}
        {--dry-run : Show what would change, save nothing}';

    protected $description = 'Replace /go/<slug> markdown links with plain text in the given posts';

    public static function unlink(string $content, array $slugs): array
    {
        $alt = implode('|', array_map(fn ($s) => preg_quote($s, '#'), $slugs));
        $count = 0;
        $out = preg_replace_callback(
            '#(?<!!)\[([^\]]+)\]\(\s*(?:https?://[^/\s)]+)?/go/(?:' . $alt . ')(?![A-Za-z0-9_-])[^)\s]*\s*\)#',
            function ($m) use (&$count) {
                $count++;

                return $m[1];
            },
            $content
        );

        return [$out, $count];
    }

    public function handle(): int
    {
        $ids = array_filter(array_map('intval', (array) $this->option('post')));
        $slugs = array_filter(array_map('strval', (array) $this->option('slug')));
        if (! $ids || ! $slugs) {
            $this->error('--post and --slug are required.');

            return self::FAILURE;
        }

        foreach (Post::whereIn('id', $ids)->get() as $post) {
            [$new, $n] = self::unlink((string) $post->content, $slugs);
            $this->line("post {$post->id}: {$n} link(s) -> plain text");
            if ($n > 0 && ! $this->option('dry-run')) {
                $post->content = $new;
                $post->saveQuietly();
            }
        }

        return self::SUCCESS;
    }
}
