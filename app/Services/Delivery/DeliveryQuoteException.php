<?php

namespace App\Services\Delivery;

use RuntimeException;

class DeliveryQuoteException extends RuntimeException
{
    public const UNAVAILABLE_MESSAGE = 'We could not calculate delivery for this address right now. Please try again.';

    public static function unavailable(): self
    {
        return new self(self::UNAVAILABLE_MESSAGE);
    }
}
