<?php

namespace Tests\Feature\Api;

/**
 * Capa 2 — Autorización por rol (middleware role:...) y por registro (ReservationPolicy).
 */
class AuthorizationTest extends ApiTestCase
{
    public function test_only_admin_can_create_room_types(): void
    {
        $payload = ['code' => 'JUN', 'name' => 'Junior Suite', 'capacity' => 3, 'nightly_rate' => 120];

        $this->postJson('/api/tipos-habitacion', $payload, $this->authHeaders($this->guest))->assertForbidden();
        $this->resetTenant();
        $this->postJson('/api/tipos-habitacion', $payload, $this->authHeaders($this->reception))->assertForbidden();
        $this->resetTenant();
        $this->postJson('/api/tipos-habitacion', $payload, $this->authHeaders($this->admin))
            ->assertCreated()
            ->assertJsonPath('data.code', 'JUN');
    }

    public function test_staff_can_list_physical_rooms_but_guests_cannot(): void
    {
        $this->getJson('/api/habitaciones', $this->authHeaders($this->reception))
            ->assertOk()
            ->assertJsonCount(5, 'data');
        $this->resetTenant();

        $this->getJson('/api/habitaciones', $this->authHeaders($this->guest))->assertForbidden();
    }

    public function test_room_type_code_is_unique_per_hotel_only(): void
    {
        // El Pacífico puede usar el mismo código que el Andes.
        $this->postJson('/api/tipos-habitacion', ['code' => 'SIM', 'name' => 'Simple', 'capacity' => 1, 'nightly_rate' => 40], $this->authHeaders($this->pacificoAdmin))
            ->assertCreated();
        $this->resetTenant();

        // Dentro del Andes, el código repetido se rechaza.
        $this->postJson('/api/tipos-habitacion', ['code' => 'SIM', 'name' => 'Otra', 'capacity' => 1, 'nightly_rate' => 40], $this->authHeaders($this->admin))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }

    public function test_a_room_cannot_point_to_a_room_type_of_another_hotel(): void
    {
        $this->postJson('/api/habitaciones', ['room_type_id' => $this->standard->id, 'number' => '999'], $this->authHeaders($this->admin))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('room_type_id');
    }

    public function test_a_guest_only_sees_their_own_reservations(): void
    {
        $mine = $this->book($this->guest, 2, 3, [[$this->simple, 1]]);
        $other = $this->book($this->guest2, 2, 3, [[$this->simple, 1]]);

        $this->getJson('/api/reservas', $this->authHeaders($this->guest))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine);
        $this->resetTenant();

        $this->getJson("/api/reservas/{$other}", $this->authHeaders($this->guest))->assertForbidden();
        $this->resetTenant();

        // La recepción ve todas las reservas del hotel.
        $this->getJson('/api/reservas', $this->authHeaders($this->reception))
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_a_guest_cannot_check_in_by_themselves(): void
    {
        $id = $this->book($this->guest, 0, 2, [[$this->simple, 1]]);
        $this->postJson("/api/reservas/{$id}/pago", ['card_token' => 'tok_visa'], $this->authHeaders($this->guest))->assertOk();
        $this->resetTenant();

        $this->putJson("/api/reservas/{$id}/estado", ['status' => 'en_curso'], $this->authHeaders($this->guest))
            ->assertForbidden();
    }

    public function test_a_guest_can_cancel_a_confirmed_reservation_before_check_in(): void
    {
        $id = $this->book($this->guest, 5, 7, [[$this->simple, 1]]);
        $this->postJson("/api/reservas/{$id}/pago", ['card_token' => 'tok_visa'], $this->authHeaders($this->guest))->assertOk();
        $this->resetTenant();

        $this->putJson("/api/reservas/{$id}/estado", ['status' => 'cancelada', 'comment' => 'Cambio de planes'], $this->authHeaders($this->guest))
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelada');
    }

    public function test_a_guest_cannot_pay_someone_elses_reservation(): void
    {
        $id = $this->book($this->guest2, 2, 3, [[$this->simple, 1]]);

        $this->postJson("/api/reservas/{$id}/pago", ['card_token' => 'tok_visa'], $this->authHeaders($this->guest))
            ->assertForbidden();
    }
}
