<?php

namespace App\Exceptions\Reservations;

use App\Enums\ReservationStatus;

class InvalidStatusTransitionException extends ReservationException
{
    public function __construct(
        public readonly ReservationStatus $from,
        public readonly ReservationStatus $to,
    ) {
        parent::__construct("Transición no permitida: {$from->value} → {$to->value}.");
    }

    public function status(): int
    {
        return 409; // Conflict: la reserva no está en un estado que permita la operación
    }

    public function context(): array
    {
        return [
            'current_status' => $this->from->value,
            'allowed_transitions' => array_map(fn (ReservationStatus $s) => $s->value, $this->from->allowedTransitions()),
        ];
    }
}
