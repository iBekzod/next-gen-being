<?php

namespace App\Domain\Profile\Ai;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Sends the (server-built, PII-masked, injection-fenced) prompt to the Mac AI service (tools/folia-ai-svc.js in the jarvis
 * repo) over a reverse SSH tunnel, so `claude -p` never runs on this small server. Spec: team/specs/folia-ai-http.md.
 *
 * Wire: POST {url}/v1/run  {model, system, prompt, timeout_s, lane}  signed with HMAC-SHA256(secret, ts \n nonce \n body)
 * (X-Ts, X-Nonce, X-Sig). The answer must carry X-Resp-Sig = HMAC(secret, "resp\n" nonce "\n" body) or it is dropped (a local
 * process squatting on the port when the tunnel is down cannot feed us ops). The secret is only ever sent as a MAC, never raw.
 *
 * Failure policy (the site must stay fast when the tunnel/Mac is gone):
 *  - connect timeout 2 s; connect error / 5xx / 502 open a circuit breaker for `breaker_seconds` (30): calls fail at once with
 *    provider_unavailable. A 2 s GET /health runs before the real request whenever nothing succeeded in the last 20 s: it also catches a stale tunnel
 *    listener (Mac asleep, sshd still holding the port) that would accept the connection and then hang until the deadline.
 *  - timeouts and Mac 502s (claude failed) open it only after `timeouts_to_open` (2) in a row (one bad request must not switch AI off for everybody).
 *  - every answer to an authenticated request is signed; an unsigned 200/429/502/503/504 is an impostor: breaker opens, nothing is believed.
 *  - 429 (Mac busy / rate cap) = ai_busy, breaker stays closed. 503 quota (Claude limit hit) opens it for `quota_breaker_seconds`.
 *  - 400/401/413 = misconfiguration: provider_unavailable + a log line (no payload), breaker stays closed.
 */
class ClaudeHttpProvider implements ProfileAiProvider
{
    private const K_OPEN = 'ai-http:open';
    private const K_ALIVE = 'ai-http:alive';
    private const K_TIMEOUTS = 'ai-http:timeouts';

    /**
     * @param null|callable(string,string,array,string,float,float):array{0:int,1:array,2:string} $transport
     *        (method, url, headers, body, connectTimeout, timeout) => [status, lower-cased headers, body]; throws HttpTransportException
     */
    public function __construct(private readonly array $cfg, private $transport = null, private ?Repository $cache = null)
    {
    }

    public function chat(ChatInput $input): ChatOutput
    {
        return $this->invoke(PromptBuilder::system(), PromptBuilder::user($input), $input->model, $input->deadline, 'chat');
    }

    public function analyzeCv(CvInput $input): ChatOutput
    {
        return $this->invoke(PromptBuilder::systemCv(), PromptBuilder::cvUser($input), $input->model, $input->deadline, 'cv');
    }

    private function invoke(string $system, string $prompt, string $model, \Carbon\CarbonInterface $deadline, string $lane): ChatOutput
    {
        $remaining = (float) now()->diffInSeconds($deadline, false);
        if ($remaining <= 1) {
            throw AiProviderException::timeout();
        }
        $secret = (string) ($this->cfg['secret'] ?? '');
        $url = rtrim((string) ($this->cfg['url'] ?? ''), '/');
        if ($secret === '' || $url === '') {
            throw AiProviderException::unavailable();
        }
        $cache = $this->cache();
        if ($cache->has(self::K_OPEN)) {
            throw AiProviderException::unavailable(); // breaker open: no network at all
        }
        if (! $cache->has(self::K_ALIVE)) { // nothing proven in the last 20 s (breaker just expired, or a stale tunnel listener after the Mac slept)
            if (! $this->healthy($url)) {
                $this->open($this->breakerSeconds());
                throw AiProviderException::unavailable();
            }
            $cache->put(self::K_ALIVE, 1, (int) ($this->cfg['alive_seconds'] ?? 20));
        }

        $remaining = (float) now()->diffInSeconds($deadline, false); // the health pre-check may have used up to 2 s
        if ($remaining <= 1) {
            throw AiProviderException::timeout();
        }
        $margin = (float) ($this->cfg['timeout_margin'] ?? 2);
        $timeoutS = max(1, (int) floor($remaining - $margin));
        $body = json_encode(['model' => $model, 'system' => $system, 'prompt' => $prompt, 'timeout_s' => $timeoutS, 'lane' => $lane], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ts = (string) time();
        $nonce = bin2hex(random_bytes(12));
        $headers = ['Content-Type' => 'application/json', 'X-Ts' => $ts, 'X-Nonce' => $nonce, 'X-Sig' => hash_hmac('sha256', $ts."\n".$nonce."\n".$body, $secret)];

        try {
            [$status, $rh, $rb] = $this->send('POST', $url.'/v1/run', $headers, $body, (float) ($this->cfg['connect_timeout'] ?? 2), $remaining);
        } catch (HttpTransportException $e) {
            if ($e->timeout) {
                $this->countFailure();
                throw AiProviderException::timeout();
            }
            $this->open($this->breakerSeconds());
            throw AiProviderException::unavailable();
        }

        // Every answer to an authenticated request is signed by the Mac. A statement that is not (an impostor on the port, e.g. while the
        // tunnel is down) is never believed, and the breaker opens so the prompt stops going to it.
        $signed = hash_equals(hash_hmac('sha256', "resp\n".$nonce."\n".$rb, $secret), (string) ($rh['x-resp-sig'] ?? ''));
        if (! $signed && ($status === 200 || in_array($status, [429, 502, 503, 504], true))) {
            $this->warn('profile.ai.http: unsigned/invalid response', ['status' => $status]);
            $this->open($this->breakerSeconds());
            throw AiProviderException::unavailable();
        }
        if ($status === 200) {
            $cache->forget(self::K_TIMEOUTS);
            $cache->put(self::K_ALIVE, 1, (int) ($this->cfg['alive_seconds'] ?? 20));

            return EnvelopeParser::parse($rb, $model);
        }
        if ($status === 429) {
            throw AiProviderException::busy();
        }
        if ($status === 504) {
            $this->countFailure();
            throw AiProviderException::timeout();
        }
        if ($status === 503 && str_contains($rb, 'quota')) {
            $this->open((int) ($this->cfg['quota_breaker_seconds'] ?? 300));
            throw AiProviderException::unavailable();
        }
        if ($status === 502) { // claude failed once (bad request/exit): not an outage, only repeated failures open the breaker
            $this->countFailure();
            throw AiProviderException::unavailable();
        }
        if ($status >= 500) {
            $this->open($this->breakerSeconds());
            throw AiProviderException::unavailable();
        }
        $this->warn('profile.ai.http: service refused the request', ['status' => $status]); // 400/401/413: config problem
        throw AiProviderException::unavailable();
    }

    private function warn(string $msg, array $ctx = []): void
    {
        try {
            Log::warning($msg, $ctx);
        } catch (\Throwable) {
            // logging must never change the outcome (also: no app in unit tests)
        }
    }

    private function healthy(string $url): bool
    {
        try {
            [$st] = $this->send('GET', $url.'/health', [], '', 2.0, 2.0);

            return $st === 200;
        } catch (HttpTransportException) {
            return false;
        }
    }

    private function breakerSeconds(): int
    {
        return (int) ($this->cfg['breaker_seconds'] ?? 30);
    }

    private function open(int $seconds): void
    {
        $this->cache()->put(self::K_OPEN, 1, max(1, $seconds));
        $this->cache()->forget(self::K_ALIVE);
        $this->cache()->forget(self::K_TIMEOUTS);
    }

    private function countFailure(): void
    {
        $c = $this->cache();
        $n = (int) $c->get(self::K_TIMEOUTS, 0) + 1;
        if ($n >= (int) ($this->cfg['timeouts_to_open'] ?? 2)) {
            $this->open($this->breakerSeconds());
        } else {
            $c->put(self::K_TIMEOUTS, $n, 120);
        }
    }

    private function cache(): Repository
    {
        return $this->cache ??= Cache::store(config('profile.cache_store'));
    }

    /** @return array{0:int,1:array,2:string} */
    private function send(string $method, string $url, array $headers, string $body, float $connectTimeout, float $timeout): array
    {
        if ($this->transport) {
            return ($this->transport)($method, $url, $headers, $body, $connectTimeout, $timeout);
        }
        try {
            $c = new \GuzzleHttp\Client(['http_errors' => false, 'allow_redirects' => false, 'proxy' => '']);
            $r = $c->request($method, $url, ['headers' => $headers, 'body' => $body, 'connect_timeout' => $connectTimeout, 'timeout' => $timeout]);
            $h = [];
            foreach ($r->getHeaders() as $k => $v) {
                $h[strtolower($k)] = implode(',', $v);
            }

            return [$r->getStatusCode(), $h, (string) $r->getBody()];
        } catch (\GuzzleHttp\Exception\ConnectException $e) {
            $ctx = $e->getHandlerContext();
            $isTimeout = in_array((int) ($ctx['errno'] ?? 0), [28], true) && (float) ($ctx['connect_time'] ?? 0) > 0; // cURL 28 after connect = read timeout
            throw new HttpTransportException($isTimeout);
        } catch (\Throwable) {
            throw new HttpTransportException(false);
        }
    }
}
