<?php

namespace App\Services\I18n;

use App\Models\Post;
use App\Models\PostTranslation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Translates a published English post into ru / uz and stores it in
 * post_translations (task #837). Two independent model calls plus the
 * deterministic validator gate publication:
 *
 *   translate (call 1) -> TranslationValidator (code, URLs, /go/, numbers, structure)
 *                      -> verify (call 2, fresh context, sees only source + translation)
 *   all green -> status published; anything else -> status draft + review notes.
 *
 * Imports from other pipelines (e.g. the Gemini batch used for the first
 * posts) go through store() so they pass the same validator.
 */
class PostTranslator
{
    public const LANG_NAMES = ['ru' => 'Russian', 'uz' => "Uzbek (Latin script, modern O'zbek lotin alifbosi, as used in Uzbekistan)"];

    public const STYLE = [
        'ru' => "natural, fluent Russian as written by a Russian-speaking senior engineer for a tech blog (clean and neutral, like a good Habr article); address the reader as 'вы'; avoid calques and bureaucratic phrasing; keep common English tech words (API, SDK, latency, WebSocket) in Latin letters.",
        'uz' => "natural, modern Uzbek in Latin script as in good Uzbek tech media (kun.uz, daryo.uz, uz.wikipedia); use the ASCII apostrophe for o' and g' and the tutuq belgisi (o'qish, g'oya, ma'lumot, qo'llanma); address the reader as 'siz'; avoid word-for-word Russian or English calques; keep common English tech words (API, SDK, latency, WebSocket, token, credit) as Uzbek engineers use them; never use Cyrillic.",
    ];

    public function __construct(private TranslationValidator $validator)
    {
    }

    public static function enabled(): bool
    {
        return (bool) config('services.anthropic.key') && (bool) config('i18n.translate.enabled', true);
    }

    /** Full pipeline for one post + locale. Returns the saved translation, or null if the model call failed. */
    public function translate(Post $post, string $locale, bool $autoPublish = true): ?PostTranslation
    {
        $src = $this->sourceFields($post);
        $raw = $this->call(
            $this->translationPrompt($locale),
            $this->serialize($src),
            (string) config('i18n.translate.model', 'claude-sonnet-5-5'),
            20000
        );
        if ($raw === null) {
            return null;
        }
        $out = $this->parse($raw);
        if ($out === null) {
            Log::warning('i18n: unparsable translation output', ['post' => $post->id, 'locale' => $locale]);

            return null;
        }

        return $this->store($post, $locale, $out, 'anthropic:' . config('i18n.translate.model', 'claude-sonnet-5-5'), $autoPublish, true);
    }

    /**
     * Validate (and optionally model-verify) a finished translation and save it.
     * $verify = false is for batches that were checked by a human/agent
     * reviewer: then pass $review with the reviewer's verdict.
     */
    public function store(Post $post, string $locale, array $out, string $by, bool $autoPublish, bool $verify, array $review = []): PostTranslation
    {
        $src = $this->sourceFields($post);
        $check = $this->validator->validate($src, $out, $locale);
        $review['validator'] = $check;
        $ok = $check['ok'];

        if ($ok && $verify) {
            $verdict = $this->verify($src, $out, $locale);
            $review['verifier'] = $verdict;
            $ok = ($verdict['verdict'] ?? '') === 'pass';
        } elseif ($ok && ! $verify) {
            $ok = (($review['verifier']['verdict'] ?? '') === 'pass');
        }

        return PostTranslation::updateOrCreate(
            ['post_id' => $post->id, 'locale' => $locale],
            [
                'title' => $out['title'],
                'excerpt' => $out['excerpt'] ?? null,
                'content' => $out['content'],
                'meta_title' => $out['meta_title'] ?? null,
                'meta_description' => $out['meta_description'] ?? null,
                'status' => ($ok && $autoPublish) ? 'published' : 'draft',
                'source_hash' => PostTranslation::hashFor($post),
                'translated_by' => $by,
                'review' => $review,
                'reviewed_at' => now(),
            ]
        );
    }

    public function sourceFields(Post $post): array
    {
        $seo = $post->seo_meta ?? [];

        return [
            'title' => (string) $post->getRawOriginal('title'),
            'excerpt' => trim((string) $post->getRawOriginal('excerpt')),
            'meta_title' => (string) ($seo['meta_title'] ?? ''),
            'meta_description' => (string) ($seo['description'] ?? ''),
            'content' => (string) $post->getRawOriginal('content'),
        ];
    }

    public function serialize(array $f): string
    {
        return "TITLE: {$f['title']}\nEXCERPT: " . str_replace("\n", ' ', (string) ($f['excerpt'] ?? ''))
            . "\nMETA_TITLE: " . ($f['meta_title'] ?? '')
            . "\nMETA_DESCRIPTION: " . ($f['meta_description'] ?? '')
            . "\n=====CONTENT=====\n" . $f['content'];
    }

    public function parse(string $text): ?array
    {
        $text = trim($text);
        $text = preg_replace('/^```(?:markdown|md)?\n(.*)\n```$/s', '$1', $text);
        [$head, $body] = array_pad(explode("=====CONTENT=====\n", $text, 2), 2, null);
        if ($body === null) {
            return null;
        }
        $map = ['TITLE' => 'title', 'EXCERPT' => 'excerpt', 'META_TITLE' => 'meta_title', 'META_DESCRIPTION' => 'meta_description'];
        $out = ['title' => '', 'excerpt' => '', 'meta_title' => '', 'meta_description' => '', 'content' => rtrim($body) . "\n"];
        foreach (explode("\n", $head) as $line) {
            if (preg_match('/^(TITLE|EXCERPT|META_TITLE|META_DESCRIPTION): ?(.*)$/', $line, $m)) {
                $out[$map[$m[1]]] = trim($m[2]);
            }
        }

        return $out['title'] !== '' ? $out : null;
    }

    public function translationPrompt(string $locale): string
    {
        $lang = self::LANG_NAMES[$locale];
        $style = self::STYLE[$locale];

        return <<<TXT
You are a professional technical translator and editor. Translate the article the user sends from English into {$lang}. Output ONLY the translated document, with no commentary and no code fence around it.

FORMAT (preserve exactly): the input starts with four header lines TITLE:, EXCERPT:, META_TITLE:, META_DESCRIPTION:, then a line `=====CONTENT=====`, then the Markdown article. Your output must have the same four header lines (translated; if a header value is empty in the input keep it empty), the same `=====CONTENT=====` line, then the full translated Markdown. Translate EVERYTHING: do not summarize, shorten, merge, reorder or add anything. Every heading, paragraph, list item, table cell and blockquote of the input must appear in the output in the same order.

DO NOT CHANGE (copy character for character): all code blocks and inline code; all URLs and link targets (including every /go/ link and the affiliate-disclosure link); all numbers, prices, currency amounts, percentages, dates, versions, units and number formatting (keep "10,000" and "\$5/month"-style figures exactly; do not re-format thousands separators or decimals); product, company and brand names (ElevenLabs, Namecheap, Cloudflare, OpenAI, Porkbun, n8n, Zapier, Make, Piper...); technical terms and identifiers engineers say in English (API, SDK, WebSocket, WebRTC, latency, token, credit, TTS, Docker, Python, React...); file names, commands, environment variables; Markdown syntax.
DO TRANSLATE: prose, headings, table header/cell text, link text (same link target), blockquote text, bold labels such as "Worth a look:", the affiliate disclosure sentence ("Some links in this post are affiliate links; ...") faithfully, and the TITLE/EXCERPT/META fields.

STYLE for this language: {$style}
Keep the author's tone and every claim exactly as strong or as weak as in English (do not add certainty, do not drop hedges such as "about", "roughly", "as read on <date>"). No translator notes. Headings should read naturally, not word for word.
TXT;
    }

    /** Independent second pass: a fresh context that only sees source and translation. */
    public function verify(array $src, array $out, string $locale): array
    {
        $lang = self::LANG_NAMES[$locale];
        $system = <<<TXT
You are an independent reviewer of a technical translation (English -> {$lang}). You see ONLY the source and the translation. Check: (1) every price, number, date, version and unit is the same in both; (2) no claim became stronger, weaker, or different (hedges kept; no added or removed facts); (3) nothing is missing, merged or invented; (4) links, /go/ links, code are unchanged; (5) the language is natural and correct for a native reader, technical terms handled as engineers write them, no Cyrillic in Uzbek Latin text. Be strict about facts, tolerant about style. Reply with JSON only: {"verdict":"pass"|"fail","issues":["..."],"quality":1-5}. Use "fail" only for a real factual/structural problem or clearly unnatural language.
TXT;
        $user = "=== ENGLISH SOURCE ===\n" . $this->serialize($src) . "\n\n=== TRANSLATION ===\n" . $this->serialize($out);
        $raw = $this->call($system, $user, (string) config('i18n.translate.verifier_model', config('i18n.translate.model', 'claude-sonnet-5-5')), 2000);
        if ($raw === null) {
            return ['verdict' => 'fail', 'issues' => ['verifier call failed'], 'quality' => 0];
        }
        if (preg_match('/\{.*\}/s', $raw, $m) && is_array($j = json_decode($m[0], true)) && isset($j['verdict'])) {
            return $j;
        }

        return ['verdict' => 'fail', 'issues' => ['verifier returned unparsable output'], 'quality' => 0];
    }

    private function call(string $system, string $user, string $model, int $maxTokens): ?string
    {
        try {
            $res = Http::withHeaders([
                'x-api-key' => (string) config('services.anthropic.key'),
                'anthropic-version' => '2023-06-01',
            ])->timeout((int) config('i18n.translate.http_timeout', 600))->post('https://api.anthropic.com/v1/messages', [
                'model' => $model,
                'max_tokens' => $maxTokens,
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => $user]],
            ]);
            if (! $res->successful()) {
                Log::warning('i18n: anthropic call failed', ['status' => $res->status(), 'body' => mb_substr($res->body(), 0, 300)]);

                return null;
            }
            if ($res->json('stop_reason') === 'max_tokens') {
                Log::warning('i18n: model output truncated (max_tokens)');

                return null;
            }

            return (string) ($res->json('content.0.text') ?? '');
        } catch (\Throwable $e) {
            Log::warning('i18n: anthropic exception: ' . $e->getMessage());

            return null;
        }
    }
}
