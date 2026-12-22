<?php

namespace App\Domain\Profile\Ai;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Runs `claude -p` as a subprocess authenticated by the server's setup-token (CLAUDE_CODE_OAUTH_TOKEN, read from a file
 * at call time). No shell (argv array), prompt on stdin, ALL tools off, no session files, timeout = the chat deadline.
 * The token and the child's stderr are never logged, stored or put into exceptions.
 *
 * Token ownership (design review 2026-12-22, finding 1): two modes.
 *  - run_as_prefix set (production web): argv becomes [...prefix, binary, ...args], e.g. `sudo -n -u folia-ai -- folia-claude -p ...`.
 *    The wrapper (ops/folia-claude.sh) runs as the `folia-ai` OS user and reads the token file itself; PHP never opens it,
 *    so a file-read/RCE bug in php-fpm (www-data) cannot reach the Claude account.
 *  - no prefix: PHP reads token_file and passes it as env. Meant for queue workers / CLI (their own OS user). Refused in a
 *    web SAPI unless allow_direct_token_in_web=true (dev), so the unsafe setup fails closed instead of silently working.
 */
class ClaudeCliProvider implements ProfileAiProvider
{
    /** @param null|callable(list<string>,string,array,float):array{0:int,1:string} $runner test seam: [exitCode, stdout] */
    public function __construct(private readonly array $cfg, private $runner = null)
    {
    }

    public function chat(ChatInput $input): ChatOutput
    {
        return $this->invoke(PromptBuilder::system(), PromptBuilder::user($input), $input->model, $input->deadline);
    }

    public function analyzeCv(CvInput $input): ChatOutput
    {
        return $this->invoke(PromptBuilder::systemCv(), PromptBuilder::cvUser($input), $input->model, $input->deadline);
    }

    private function invoke(string $system, string $prompt, string $model, \Carbon\CarbonInterface $deadline): ChatOutput
    {
        $remaining = (float) now()->diffInSeconds($deadline, false);
        if ($remaining <= 1) {
            throw AiProviderException::timeout();
        }
        $prefix = array_values(array_filter((array) ($this->cfg['run_as_prefix'] ?? []), 'is_string'));
        $token = $prefix === [] ? $this->token() : null; // wrapper mode: the token never enters this process
        $cmd = [
            ...$prefix,
            $this->cfg['binary'] ?? 'claude', '-p',
            '--model', $model,
            '--output-format', 'json',
            '--tools', '',
            '--no-session-persistence',
            '--disable-slash-commands',
            '--strict-mcp-config',
            '--system-prompt', $system, // REPLACES the default Claude Code prompt
            ...(array) ($this->cfg['extra_args'] ?? []),
        ];
        $env = [
            'ANTHROPIC_API_KEY' => false, 'ANTHROPIC_AUTH_TOKEN' => false, // force the setup-token
            'TELEGRAM_BOT_TOKEN' => false, 'TELEGRAM_STATE_DIR' => false,   // never inherit another bot's token
        ];
        if ($token !== null) {
            $env['CLAUDE_CODE_OAUTH_TOKEN'] = $token;
        }
        [$exit, $stdout] = $this->run($cmd, $prompt, $env, $remaining);
        if ($exit !== 0) {
            throw AiProviderException::unavailable();
        }

        return $this->parse($stdout, $model);
    }

    /** @return array{0:int,1:string} */
    private function run(array $cmd, string $stdin, array $env, float $timeout): array
    {
        if ($this->runner) {
            return ($this->runner)($cmd, $stdin, $env, $timeout);
        }
        $p = new Process($cmd, $this->cfg['cwd'] ?? sys_get_temp_dir(), $env, $stdin, $timeout);
        try {
            $p->run();
        } catch (ProcessTimedOutException) {
            throw AiProviderException::timeout();
        } catch (\Throwable) {
            throw AiProviderException::unavailable();
        }

        return [(int) $p->getExitCode(), $p->getOutput()];
    }

    private function token(): string
    {
        $sapi = (string) ($this->cfg['sapi'] ?? PHP_SAPI);
        if (! in_array($sapi, ['cli', 'phpdbg'], true) && empty($this->cfg['allow_direct_token_in_web'])) {
            throw AiProviderException::unavailable(); // web request without run_as_prefix: never let www-data read the token
        }
        $file = (string) ($this->cfg['token_file'] ?? '');
        $t = $file !== '' && is_readable($file) ? trim((string) file_get_contents($file)) : '';
        if ($t === '') {
            throw AiProviderException::unavailable();
        }

        return $t;
    }

    private function parse(string $stdout, string $model): ChatOutput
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
