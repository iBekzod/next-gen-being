<?php

namespace App\Domain\Profile\Ai;

/** Network-level failure of the http provider. `timeout` = the connection was made but the answer did not come in time. */
final class HttpTransportException extends \RuntimeException
{
    public function __construct(public readonly bool $timeout = false)
    {
        parent::__construct($timeout ? 'timeout' : 'connect');
    }
}
