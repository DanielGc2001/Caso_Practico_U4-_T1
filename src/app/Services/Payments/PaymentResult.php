<?php

namespace App\Services\Payments;

final class PaymentResult
{
    private function __construct(
        public readonly bool $approved,
        public readonly ?string $reference,
        public readonly ?string $message,
    ) {
    }

    public static function approved(string $reference): self
    {
        return new self(true, $reference, null);
    }

    public static function declined(string $message): self
    {
        return new self(false, null, $message);
    }
}
