<?php

namespace App\Domain\Profile\Ai;

final class ChatOutput
{
    /** @param list<string> $suggestions @param list<array> $ops */
    public function __construct(
        public readonly string $reply,
        public readonly array $suggestions = [],
        public readonly array $ops = [],
        public readonly ?string $model = null,
        public readonly int $tokensIn = 0,
        public readonly int $tokensOut = 0,
        public readonly int $cacheRead = 0,
    ) {
    }
}
