<?php

namespace App\Exceptions\Reservations;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Error de negocio del flujo de reservas. Se lanza dentro de la
 * transacción (provocando ROLLBACK) y Laravel lo convierte en una
 * respuesta JSON con el código HTTP adecuado.
 */
abstract class ReservationException extends RuntimeException
{
    abstract public function status(): int;

    /** @return array<string, mixed> */
    public function context(): array
    {
        return [];
    }

    public function render(Request $request): JsonResponse|false
    {
        if (! $request->expectsJson() && ! $request->is('api/*')) {
            return false; // en la web lo maneja el controlador con back()->withErrors()
        }

        return response()->json(['message' => $this->getMessage()] + $this->context(), $this->status());
    }
}
