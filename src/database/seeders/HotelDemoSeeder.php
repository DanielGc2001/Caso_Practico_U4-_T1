<?php

namespace Database\Seeders;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\Tenant;
use App\Models\User;
use App\Services\ReservationService;
use App\Tenancy\TenantManager;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Tipos de habitación, habitaciones y reservas de demostración por hotel.
 *
 * Las reservas se crean con el MISMO ReservationService que usa la API, así
 * los datos de ejemplo pasan por las mismas reglas (disponibilidad, totales,
 * historial). Para tener estadías ya terminadas o en curso se "viaja en el
 * tiempo" con Carbon::setTestNow() solo durante el seeding.
 * Idempotente: si el hotel ya tiene reservas no crea más.
 */
class HotelDemoSeeder extends Seeder
{
    public function run(TenantManager $tenancy, ReservationService $service): void
    {
        $catalog = [
            'andes' => [
                // código, nombre, capacidad, tarifa, habitaciones [número => activa]
                ['SIM', 'Simple', 1, 45.00, ['101' => true, '102' => true, '103' => true]],
                ['DOB', 'Doble', 2, 70.00, ['201' => true, '202' => false, '203' => true, '204' => true]],
                ['FAM', 'Familiar', 4, 110.00, ['301' => true, '302' => true]],
                ['SUI', 'Suite', 2, 150.00, ['401' => true]],
            ],
            'pacifico' => [
                ['EST', 'Estándar', 2, 60.00, ['10' => true, '11' => true, '12' => true]],
                ['VMA', 'Vista al mar', 3, 95.00, ['20' => true, '21' => true]],
            ],
        ];

        $types = [];
        foreach ($catalog as $slug => $rows) {
            $tenant = Tenant::where('slug', $slug)->firstOrFail();
            $tenancy->setTenant($tenant);

            foreach ($rows as [$code, $name, $capacity, $rate, $rooms]) {
                $type = $tenant->roomTypes()->firstOrCreate(
                    ['code' => $code],
                    ['name' => $name, 'capacity' => $capacity, 'nightly_rate' => $rate],
                );
                $types[$slug][$code] = $type->id;

                foreach ($rooms as $number => $active) {
                    $tenant->rooms()->firstOrCreate(
                        ['number' => (string) $number],
                        ['room_type_id' => $type->id, 'floor' => (int) substr((string) $number, 0, 1), 'is_active' => $active],
                    );
                }
            }
        }

        $this->seedAndes($tenancy, $service, $types['andes']);
        $this->seedPacifico($tenancy, $service, $types['pacifico']);

        Carbon::setTestNow(); // vuelve al reloj real
    }

    private function seedAndes(TenantManager $tenancy, ReservationService $service, array $t): void
    {
        $tenancy->setTenant(Tenant::where('slug', 'andes')->firstOrFail());
        if (Reservation::exists()) {
            return;
        }

        $hugo = User::where('email', 'hugo@andes.test')->firstOrFail();
        $paola = User::where('email', 'paola@andes.test')->firstOrFail();
        $rita = User::where('email', 'rita@andes.test')->firstOrFail();
        $today = Carbon::today();
        $d = fn (int $days) => $today->copy()->addDays($days)->toDateString();

        // 1) Finalizada: estadía de hace una semana (viaje en el tiempo).
        Carbon::setTestNow($today->copy()->subDays(7)->setTime(10, 0));
        $r1 = $service->placeReservation($hugo, $d(-7), $d(-5), [['room_type_id' => $t['DOB'], 'quantity' => 1]], 2, 'Aniversario')['reservation'];
        $service->pay($r1, ['card_token' => 'tok_visa'], $hugo);
        $service->changeStatus($r1, ReservationStatus::EnCurso, $rita, 'Check-in 14:00');
        Carbon::setTestNow($today->copy()->subDays(5)->setTime(11, 0));
        $service->changeStatus($r1, ReservationStatus::Finalizada, $rita, 'Check-out sin novedades');

        // 2) En curso: llegó ayer, sale en dos días.
        Carbon::setTestNow($today->copy()->subDay()->setTime(15, 0));
        $r2 = $service->placeReservation($paola, $d(-1), $d(2), [['room_type_id' => $t['FAM'], 'quantity' => 1]], 4, 'Viaje familiar')['reservation'];
        $service->pay($r2, ['card_token' => 'tok_visa'], $paola);
        $service->changeStatus($r2, ReservationStatus::EnCurso, $rita, 'Check-in con 2 niños');
        Carbon::setTestNow();

        // 3) Confirmada (pagada): la suite la próxima semana.
        $r3 = $service->placeReservation($hugo, $d(7), $d(10), [['room_type_id' => $t['SUI'], 'quantity' => 1]], 2)['reservation'];
        $service->pay($r3, ['card_token' => 'tok_visa'], $hugo);

        // 4) Pendiente de pago: dos simples.
        $service->placeReservation($hugo, $d(3), $d(5), [['room_type_id' => $t['SIM'], 'quantity' => 2]], 2, 'Viaje de trabajo');

        // 5) Cancelada por el huésped: sus habitaciones quedaron libres.
        $r5 = $service->placeReservation($paola, $d(14), $d(16), [['room_type_id' => $t['DOB'], 'quantity' => 1]], 2)['reservation'];
        $service->changeStatus($r5, ReservationStatus::Cancelada, $paola, 'Cambio de planes');
    }

    private function seedPacifico(TenantManager $tenancy, ReservationService $service, array $t): void
    {
        $tenancy->setTenant(Tenant::where('slug', 'pacifico')->firstOrFail());
        if (Reservation::exists()) {
            return;
        }

        $lucia = User::where('email', 'lucia@pacifico.test')->firstOrFail();
        $today = Carbon::today();

        $r1 = $service->placeReservation($lucia, $today->copy()->addDays(5)->toDateString(), $today->copy()->addDays(8)->toDateString(),
            [['room_type_id' => $t['VMA'], 'quantity' => 1]], 3, 'Feriado')['reservation'];
        $service->pay($r1, ['card_token' => 'tok_visa'], $lucia);

        $service->placeReservation($lucia, $today->copy()->addDays(20)->toDateString(), $today->copy()->addDays(22)->toDateString(),
            [['room_type_id' => $t['EST'], 'quantity' => 1]], 2);
    }
}
