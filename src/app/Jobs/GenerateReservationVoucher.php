<?php

namespace App\Jobs;

use App\Models\Reservation;
use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Genera el comprobante de la reserva en segundo plano cuando se confirma.
 *
 * Se guarda como HTML imprimible en storage/app/private/vouchers/{hotel}/.
 * Para PDF basta instalar barryvdh/laravel-dompdf y reemplazar el put() por
 * Pdf::loadView('vouchers.reservation', ...)->save(...).
 */
class GenerateReservationVoucher implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $reservationId,
        public readonly int $tenantId,
    ) {
    }

    public function handle(TenantManager $tenancy): void
    {
        $tenant = Tenant::findOrFail($this->tenantId);
        $tenancy->setTenant($tenant);

        $reservation = Reservation::with(['stays.room', 'stays.roomType', 'user'])->find($this->reservationId);
        if (! $reservation) {
            return;
        }

        $html = view('vouchers.reservation', ['reservation' => $reservation, 'tenant' => $tenant])->render();

        Storage::disk('local')->put("vouchers/{$tenant->slug}/{$reservation->code}.html", $html);
    }
}
