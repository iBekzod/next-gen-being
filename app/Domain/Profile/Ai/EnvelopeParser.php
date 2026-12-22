<?php

namespace App\Domain\Profile\Ai;

/** Turns a `claude -p --output-format json` envelope (or the Mac service's trimmed copy of it) into a ChatOutput. Shared by the cli and http providers. */
final class EnvelopeParser
{
    public static function parse(string $stdout, string $model): ChatOutput
    {
        $env = json_decode($stdout, true);
        if (! is_array($env) || ($env['is_error'] ?? false) || ! is_string($env['result'] ?? null)) {
            throw AiProviderException::badOutput();
        }
        $j = self::extractJson($env['result']);
        if (! is_array($j) || ! is_string($j['reply'] ?? null)) {
            throw AiProviderException::badOutput();
        }
        $ops = $j['ops'] ?? [];
        $sug = array_values(array_filter((array) ($j['suggestions'] ?? []), 'is_string'));
        $u = $env['usage'] ?? [];

        return new ChatOutput(
            mb_substr($j['reply'], 0, 600), array_slice($sug, 0, 4), is_array($ops) ? $ops : [], $model,
            (int) ($u['input_tokens'] ?? 0), (int) ($u['output_tokens'] ?? 0), (int) ($u['cache_read_input_tokens'] ?? 0)
        );
    }

    /**
     * The model often wraps its JSON in a ```json fence or adds prose. Fences are stripped, then the FIRST balanced
     * object is taken (braces inside strings do not count). Anything else is null (= ai_bad_output).
     */
    public static function extractJson(string $text): ?array
    {
        $text = preg_replace('/```[a-zA-Z0-9_-]*/', '', $text) ?? $text;
        $n = strlen($text);
        for ($start = strpos($text, '{'); $start !== false && $start < $n; $start = strpos($text, '{', $start + 1)) {
            $depth = 0;
            $inStr = false;
            for ($i = $start; $i < $n; $i++) {
                $c = $text[$i];
                if ($inStr) {
                    if ($c === '\\') {
                        $i++;
                    } elseif ($c === '"') {
                        $inStr = false;
                    }
                } elseif ($c === '"') {
                    $inStr = true;
                } elseif ($c === '{') {
                    $depth++;
                } elseif ($c === '}' && --$depth === 0) {
                    $j = json_decode(substr($text, $start, $i - $start + 1), true);
                    if (is_array($j)) {
                        return $j;
                    }
                    break; // not valid JSON: try the next '{'
                }
            }
        }

        return null;
    }
}
