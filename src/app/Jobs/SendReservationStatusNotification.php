<?php

namespace App\Jobs;

use App\Models\Reservation;
use App\Models\Tenant;
use App\Notifications\ReservationStatusChanged;
use App\Tenancy\TenantManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Correo al huésped cada vez que su reserva cambia de estado.
 *
 * Corre en un worker (php artisan queue:work), fuera del ciclo HTTP: la API
 * responde al instante y el correo se envía después.
 *
 * El worker no pasa por ningún middleware, así que el job reconstruye el
 * contexto del tenant a partir del tenant_id que viaja en el payload.
 */
class SendReservationStatusNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> segundos de espera entre reintentos */
    public array $backoff = [10, 60];

    public function __construct(
        public readonly int $reservationId,
        public readonly int $tenantId,
    ) {
    }

    public function handle(TenantManager $tenancy): void
    {
        $tenancy->setTenant(Tenant::findOrFail($this->tenantId));

        $reservation = Reservation::with('user')->find($this->reservationId);

        if (! $reservation || ! $reservation->user) {
            return;
        }

        $reservation->user->notify(new ReservationStatusChanged($reservation));
    }
}
