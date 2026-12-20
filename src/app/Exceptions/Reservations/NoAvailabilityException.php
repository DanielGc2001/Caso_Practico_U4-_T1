<?php

namespace App\Exceptions\Reservations;

use App\Models\RoomType;

class NoAvailabilityException extends ReservationException
{
    public function __construct(
        public readonly ?RoomType $roomType = null,
        public readonly int $requested = 0,
        public readonly int $available = 0,
    ) {
        parent::__construct($roomType
            ? "No hay disponibilidad de \"{$roomType->name}\" para esas fechas: solicitadas {$requested}, libres {$available}."
            : 'Las habitaciones elegidas acaban de ser reservadas por otra persona. Intenta de nuevo.');
    }

    public function status(): int
    {
        return 422;
    }

    public function context(): array
    {
        return array_filter([
            'errors' => ['rooms' => [$this->getMessage()]],
            'room_type_id' => $this->roomType?->id,
            'available' => $this->roomType ? $this->available : null,
        ], fn ($v) => $v !== null);
    }
}
