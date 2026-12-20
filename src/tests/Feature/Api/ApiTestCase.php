<?php

namespace Tests\Feature\Api;

use App\Auth\JwtService;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\RoomType;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Base de las pruebas de la API: dos hoteles (andes y pacifico) con usuarios
 * de cada rol y un pequeño inventario de habitaciones.
 *
 *   Hotel Andes:    Simple  (1 pers, $45)  → 101, 102
 *                   Doble   (2 pers, $70)  → 201 activa, 202 en mantenimiento
 *                   Suite   (2 pers, $150) → 401 (una sola: ideal para probar choques)
 *   Hotel Pacífico: Estándar (2 pers, $60) → 10
 */
abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected Tenant $andes;
    protected Tenant $pacifico;
    protected User $admin;
    protected User $reception;
    protected User $guest;
    protected User $guest2;
    protected User $pacificoAdmin;
    protected RoomType $simple;
    protected RoomType $double;
    protected RoomType $suite;
    protected RoomType $standard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->andes = Tenant::create(['name' => 'Hotel Andes', 'slug' => 'andes']);
        $this->pacifico = Tenant::create(['name' => 'Hotel Pacífico', 'slug' => 'pacifico']);

        $this->admin = $this->makeUser($this->andes, 'admin', 'ana@andes.test');
        $this->reception = $this->makeUser($this->andes, 'recepcionista', 'rita@andes.test');
        $this->guest = $this->makeUser($this->andes, 'huesped', 'hugo@andes.test');
        $this->guest2 = $this->makeUser($this->andes, 'huesped', 'paola@andes.test');
        $this->pacificoAdmin = $this->makeUser($this->pacifico, 'admin', 'pedro@pacifico.test');

        $this->simple = $this->roomType($this->andes, 'SIM', 'Simple', 1, 45, ['101', '102']);
        $this->double = $this->roomType($this->andes, 'DOB', 'Doble', 2, 70, ['201']);
        $this->andes->rooms()->create(['room_type_id' => $this->double->id, 'number' => '202', 'is_active' => false]);
        $this->suite = $this->roomType($this->andes, 'SUI', 'Suite', 2, 150, ['401']);
        $this->standard = $this->roomType($this->pacifico, 'EST', 'Estándar', 2, 60, ['10']);
    }

    protected function makeUser(Tenant $tenant, string $role, string $email): User
    {
        return User::create([
            'name' => ucfirst(strtok($email, '@')),
            'email' => $email,
            'password' => 'password',
            'tenant_id' => $tenant->id,
            'role' => $role,
        ]);
    }

    protected function roomType(Tenant $tenant, string $code, string $name, int $capacity, float $rate, array $numbers): RoomType
    {
        $type = $tenant->roomTypes()->create(['code' => $code, 'name' => $name, 'capacity' => $capacity, 'nightly_rate' => $rate]);
        foreach ($numbers as $number) {
            $tenant->rooms()->create(['room_type_id' => $type->id, 'number' => $number]);
        }

        return $type;
    }

    /** Fecha relativa a hoy, en formato Y-m-d. */
    protected function day(int $offset): string
    {
        return today()->addDays($offset)->toDateString();
    }

    /** Cabeceras de una petición autenticada con el JWT del usuario. */
    protected function authHeaders(User $user): array
    {
        $token = app(JwtService::class)->issue($user)['token'];

        return ['Authorization' => "Bearer {$token}", 'Accept' => 'application/json'];
    }

    /** @param list<array{0: RoomType, 1: int}> $rooms */
    protected function payload(int $from, int $to, array $rooms, int $guests = 1): array
    {
        return [
            'check_in' => $this->day($from),
            'check_out' => $this->day($to),
            'guests' => $guests,
            'rooms' => array_map(fn ($r) => ['room_type_id' => $r[0]->id, 'quantity' => $r[1]], $rooms),
        ];
    }

    /** Crea una reserva vía API y devuelve su id. */
    protected function book(User $user, int $from, int $to, array $rooms, int $guests = 1): int
    {
        $response = $this->postJson('/api/reservas', $this->payload($from, $to, $rooms, $guests), $this->authHeaders($user))
            ->assertCreated();

        $this->resetTenant();

        return $response->json('data.id');
    }

    /**
     * En producción cada request HTTP es un proceso nuevo; en las pruebas el
     * singleton TenantManager sobrevive entre peticiones, así que se limpia.
     */
    protected function resetTenant(): void
    {
        $this->app->forgetInstance(TenantManager::class);
    }

    protected function statusOf(int $reservationId): string
    {
        return Reservation::withoutGlobalScopes()->findOrFail($reservationId)->status->value;
    }

    protected function activeStays(): int
    {
        return ReservationRoom::withoutGlobalScopes()->where('is_active', true)->count();
    }
}
