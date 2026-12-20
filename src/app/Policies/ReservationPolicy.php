<?php

namespace App\Policies;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;

/**
 * Autorización a nivel de registro (complementa al middleware de rol).
 * El aislamiento entre hoteles ya lo resolvió el global scope del tenant;
 * aquí se decide qué puede hacer cada usuario DENTRO de su hotel.
 */
class ReservationPolicy
{
    public function view(User $user, Reservation $reservation): bool
    {
        return $user->isStaff() || $reservation->user_id === $user->id;
    }

    public function pay(User $user, Reservation $reservation): bool
    {
        return $user->isStaff() || $reservation->user_id === $user->id;
    }

    /**
     * Personal: cualquier transición válida (confirmar pago en recepción, check-in, check-out, cancelar).
     * Huésped: solo cancelar su propia reserva antes del check-in.
     */
    public function updateStatus(User $user, Reservation $reservation, ReservationStatus $to): bool
    {
        if ($user->isStaff()) {
            return true;
        }

        return $reservation->user_id === $user->id
            && $to === ReservationStatus::Cancelada
            && in_array($reservation->status, [ReservationStatus::Pendiente, ReservationStatus::Confirmada], true);
    }
}
