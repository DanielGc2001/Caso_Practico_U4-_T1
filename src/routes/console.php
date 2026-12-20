<?php

use App\Services\ReservationService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Libera las reservas que quedaron "pendientes" sin pago: pasan a
| "cancelada" y sus habitaciones vuelven a estar disponibles.
| Manual:     php artisan reservas:expirar
| Automático: php artisan schedule:work  (cada 5 minutos)
*/
Artisan::command('reservas:expirar {--minutos= : Minutos de gracia (por defecto config/reservations.php)}', function (ReservationService $service) {
    $minutes = (int) ($this->option('minutos') ?: config('reservations.pending_ttl_minutes'));
    $count = $service->expirePending($minutes);

    $this->info("Reservas pendientes liberadas: {$count}");
})->purpose('Cancela reservas pendientes sin pago y libera sus habitaciones');

Schedule::command('reservas:expirar')->everyFiveMinutes()->withoutOverlapping();
