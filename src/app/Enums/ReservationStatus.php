<?php

namespace App\Enums;

/**
 * Máquina de estados de la reserva.
 *
 *   pendiente ──► confirmada ──► en_curso ──► finalizada
 *       │             │          (check-in)   (check-out)
 *       └─────────────┴──────► cancelada
 *
 * Una vez que el huésped hizo check-in ya no se puede cancelar.
 * "finalizada" y "cancelada" son estados finales.
 */
enum ReservationStatus: string
{
    case Pendiente = 'pendiente';
    case Confirmada = 'confirmada';
    case EnCurso = 'en_curso';
    case Finalizada = 'finalizada';
    case Cancelada = 'cancelada';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pendiente => [self::Confirmada, self::Cancelada],
            self::Confirmada => [self::EnCurso, self::Cancelada],
            self::EnCurso => [self::Finalizada],
            self::Finalizada, self::Cancelada => [],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /** ¿La reserva sigue ocupando habitaciones en el calendario? */
    public function holdsRooms(): bool
    {
        return $this !== self::Cancelada;
    }

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Pendiente de pago',
            self::Confirmada => 'Confirmada',
            self::EnCurso => 'En curso',
            self::Finalizada => 'Finalizada',
            self::Cancelada => 'Cancelada',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
