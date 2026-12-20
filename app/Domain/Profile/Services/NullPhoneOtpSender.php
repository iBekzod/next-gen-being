<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Support\ProfileApiException;

class NullPhoneOtpSender implements PhoneOtpSender
{
    public function send(string $e164, string $code, string $lang): void
    {
        throw ProfileApiException::make('provider_not_configured', 'SMS xizmati sozlanmagan.', 503);
    }
}
