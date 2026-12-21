<?php

namespace App\Domain\Profile\Export;

class ExportRenderException extends \RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message = '')
    {
        parent::__construct($message ?: $errorCode);
    }
}
