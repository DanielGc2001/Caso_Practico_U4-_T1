<?php

namespace Tests\Feature\Api;

/**
 * Aislamiento multitenant: ningún hotel ve ni toca datos de otro.
 */
class TenantIsolationTest extends ApiTestCase
{
    public function test_a_hotel_cannot_read_a_reservation_from_another_hotel(): void
    {
        $id = $this->book($this->guest, 2, 4, [[$this->simple, 1]]);

        // El admin del Pacífico conoce el id, pero para su hotel esa reserva "no existe".
        $this->getJson("/api/reservas/{$id}", $this->authHeaders($this->pacificoAdmin))
            ->assertNotFound();
    }

    public function test_a_hotel_cannot_cancel_a_reservation_from_another_hotel(): void
    {
        $id = $this->book($this->guest, 2, 4, [[$this->simple, 1]]);

        $this->putJson("/api/reservas/{$id}/estado", ['status' => 'cancelada'], $this->authHeaders($this->pacificoAdmin))
            ->assertNotFound();

        $this->assertSame('pendiente', $this->statusOf($id));
    }

    public function test_listings_only_contain_rows_of_the_current_hotel(): void
    {
        $this->book($this->guest, 2, 4, [[$this->simple, 1]]);
        $this->book($this->pacificoAdmin, 2, 4, [[$this->standard, 1]], 2);

        $this->getJson('/api/reservas', $this->authHeaders($this->pacificoAdmin))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->resetTenant();

        $this->getJson('/api/tipos-habitacion', $this->authHeaders($this->pacificoAdmin))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'EST');
    }

    public function test_booking_a_room_type_of_another_hotel_fails(): void
    {
        $this->postJson('/api/reservas', $this->payload(2, 4, [[$this->standard, 1]]), $this->authHeaders($this->guest))
            ->assertUnprocessable();

        $this->assertSame(0, $this->activeStays());
    }

    public function test_x_tenant_header_must_match_the_token(): void
    {
        $headers = $this->authHeaders($this->guest) + ['X-Tenant' => 'pacifico'];

        $this->getJson('/api/reservas', $headers)->assertForbidden();
    }

    public function test_new_records_get_the_hotel_from_the_token_not_from_the_payload(): void
    {
        // Intento de inyectar tenant_id en el body: se ignora.
        $this->postJson('/api/tipos-habitacion', [
            'code' => 'PEN', 'name' => 'Penthouse', 'capacity' => 4, 'nightly_rate' => 300, 'tenant_id' => $this->pacifico->id,
        ], $this->authHeaders($this->admin))->assertCreated();

        $this->assertDatabaseHas('room_types', ['code' => 'PEN', 'tenant_id' => $this->andes->id]);
    }
}
