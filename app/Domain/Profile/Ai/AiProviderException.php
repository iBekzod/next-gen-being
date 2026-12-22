<?php

namespace App\Domain\Profile\Ai;

use RuntimeException;

/** Provider-level failure. `code` is the API error code it maps to (ai_timeout 504, provider_unavailable 503, ai_bad_output 502). */
class AiProviderException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly int $status, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $errorCode);
    }

    public static function timeout(): self
    {
        return new self('ai_timeout', 504, 'AI javob bermadi.');
    }

    public static function unavailable(): self
    {
        return new self('provider_unavailable', 503, 'AI xizmati hozir mavjud emas.');
    }

    public static function busy(): self
    {
        return new self('ai_busy', 503, 'AI hozir band. Bir ozdan keyin urinib ko\'ring.');
    }

    public static function badOutput(): self
    {
        return new self('ai_bad_output', 502, 'AI javobi yaroqsiz.');
    }
}
