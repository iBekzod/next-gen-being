<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Services\I18n\PostTranslator;
use Illuminate\Console\Command;

/**
 * Import a finished translation file (TITLE:/EXCERPT:/META_*: header lines,
 * =====CONTENT=====, markdown) made outside the app, e.g. by the Gemini batch
 * for the first affiliate posts. It goes through the same validator; the
 * independent reviewer's verdict must be supplied (--verdict=pass).
 */
class ImportPostTranslation extends Command
{
    protected $signature = 'i18n:import
        {post : Post id}
        {locale : ru|uz}
        {file : Path to the translated document}
        {--by=gemini : Pipeline label}
        {--verdict=fail : Independent reviewer verdict (pass|fail)}
        {--review= : Path to a JSON file with the reviewer report}
        {--draft : Save as draft even if everything passes}';

    protected $description = 'Validate and store an externally made translation (task #837)';

    public function handle(PostTranslator $translator): int
    {
        $post = Post::findOrFail((int) $this->argument('post'));
        $locale = $this->argument('locale');
        abort_unless(in_array($locale, ['ru', 'uz'], true), 1, 'locale must be ru or uz');
        $out = $translator->parse((string) file_get_contents($this->argument('file')));
        if (! $out) {
            $this->error('Cannot parse file (needs TITLE: header and =====CONTENT=====).');

            return self::FAILURE;
        }
        $review = ['verifier' => ['verdict' => $this->option('verdict')]];
        if ($this->option('review') && is_file($this->option('review'))) {
            $review['verifier'] = array_merge($review['verifier'], json_decode(file_get_contents($this->option('review')), true) ?: []);
            $review['verifier']['verdict'] = $this->option('verdict');
        }
        $t = $translator->store($post, $locale, $out, $this->option('by'), ! $this->option('draft'), false, $review);
        $this->info("post {$post->id} {$locale}: {$t->status}");
        foreach ($t->review['validator']['problems'] ?? [] as $p) {
            $this->warn(' - ' . $p);
        }

        return $t->status === 'published' ? self::SUCCESS : self::FAILURE;
    }
}
