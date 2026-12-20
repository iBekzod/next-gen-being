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
}
