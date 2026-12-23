<?php

namespace App\Services\Sms;

class SmsResult
{
    public function __construct(
        public readonly bool $success,
        public readonly ?string $messageId = null,
        public readonly ?string $providerStatus = null,
        public readonly ?string $error = null,
    ) {}

    public static function success(?string $messageId = null, ?string $providerStatus = null): self
    {
        return new self(true, $messageId, $providerStatus);
    }

    public static function failure(string $error, ?string $messageId = null, ?string $providerStatus = null): self
    {
        return new self(false, $messageId, $providerStatus, $error);
    }
}
