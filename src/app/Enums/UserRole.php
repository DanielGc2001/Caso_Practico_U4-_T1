<?php

namespace App\Enums;

/**
 * Roles de usuario dentro de un hotel (RBAC).
 *
 *                  Habitaciones  Ver todas las reservas  Check-in/out  Reservar y pagar
 *   admin               ✔                 ✔                   ✔               ✔
 *   recepcionista       ✘                 ✔                   ✔               ✔
 *   huesped             ✘           ✘ (solo las suyas)        ✘        ✔ (las suyas)
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Recepcionista = 'recepcionista';
    case Huesped = 'huesped';

    public function isStaff(): bool
    {
        return $this === self::Admin || $this === self::Recepcionista;
    }
}
