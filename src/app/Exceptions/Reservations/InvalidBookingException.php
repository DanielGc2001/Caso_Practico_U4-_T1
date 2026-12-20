<?php

namespace App\Exceptions\Reservations;

/**
 * Regla de negocio incumplida al reservar o al operar la estadía:
 * tipo de habitación inexistente, más huéspedes que la capacidad,
 * check-in antes de la fecha de llegada, etc.
 */
class InvalidBookingException extends ReservationException
{
    public function __construct(string $message, private readonly string $field = 'rooms')
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return 422;
    }

    public function context(): array
    {
        return ['errors' => [$this->field => [$this->getMessage()]]];
    }
}
