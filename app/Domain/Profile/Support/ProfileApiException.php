<?php

namespace App\Domain\Profile\Support;

use RuntimeException;

/**
 * Error rendered as {"code","message","field"} (see ProfileServiceProvider).
 * `code` is a stable machine string the apps switch on; `message` is human text.
 */
class ProfileApiException extends RuntimeException
{
    /** @param array<string,string|int> $headers */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly ?string $field = null,
        public readonly array $headers = [],
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public static function make(string $code, string $message, int $status = 400, ?string $field = null, array $extra = []): self
    {
        return new self($code, $message, $status, $field, [], $extra);
    }

    /**
     * Transient errors describe a momentary condition (busy, rate limit, provider down), not the request itself:
     * Idempotent frees the key so the client retries with the SAME key. Deterministic business errors are stored.
     */
    public function isTransient(): bool
    {
        return $this->status >= 500
            || in_array($this->status, (array) config('profile.idempotency.transient_statuses', []), true)
            || in_array($this->errorCode, (array) config('profile.idempotency.transient_codes', []), true);
    }
}
