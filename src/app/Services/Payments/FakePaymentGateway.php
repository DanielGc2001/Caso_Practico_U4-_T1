<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Reservation;
use Illuminate\Support\Str;

/**
 * Pasarela simulada para desarrollo y pruebas.
 *
 * Reglas de la simulación (como las tarjetas de prueba de una pasarela real):
 *   - card_token "tok_declined" → pago rechazado.
 *   - cualquier otro valor       → pago aprobado con una referencia única.
 */
class FakePaymentGateway implements PaymentGateway
{
    public function charge(Reservation $reservation, array $paymentData): PaymentResult
    {
        $token = (string) ($paymentData['card_token'] ?? '');

        if ($token === 'tok_declined') {
            return PaymentResult::declined('La entidad emisora rechazó la transacción.');
        }

        return PaymentResult::approved('PAY-'.Str::upper(Str::random(12)));
    }
}
