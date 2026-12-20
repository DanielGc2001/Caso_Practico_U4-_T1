<?php

namespace App\Exceptions\Reservations;

class PaymentDeclinedException extends ReservationException
{
    public function status(): int
    {
        return 402; // Payment Required
    }
}
