<?php

namespace App\Domain\Profile\Services;

/** SMS provider seam. No provider is chosen yet (owner question 7); bind a real one in ProfileServiceProvider. */
interface PhoneOtpSender
{
    public function send(string $e164, string $code, string $lang): void;
}
