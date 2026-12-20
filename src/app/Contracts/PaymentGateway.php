<?php

namespace App\Contracts;

use App\Models\Reservation;
use App\Services\Payments\PaymentResult;

/**
 * Contrato de la pasarela de pagos. El ReservationService depende de esta
 * interfaz y no de una implementación concreta: el Service Container decide
 * cuál inyectar (FakePaymentGateway en desarrollo y pruebas, una pasarela
 * real como PayPhone, Kushki o Stripe en producción).
 */
interface PaymentGateway
{
    /**
     * @param  array<string, mixed>  $paymentData  datos enviados por el cliente (token de tarjeta, etc.)
     */
    public function charge(Reservation $reservation, array $paymentData): PaymentResult;
}
