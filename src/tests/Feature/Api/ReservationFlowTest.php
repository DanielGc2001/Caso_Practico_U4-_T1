<?php

namespace Tests\Feature\Api;

use App\Jobs\GenerateReservationVoucher;
use App\Jobs\SendReservationStatusNotification;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use Illuminate\Support\Facades\Queue;

/**
 * Flujo transaccional: disponibilidad, reserva, pago, check-in, check-out y cancelación.
 */
class ReservationFlowTest extends ApiTestCase
{
    public function test_booking_computes_totals_assigns_rooms_and_queues_a_notification(): void
    {
        Queue::fake();

        $response = $this->postJson('/api/reservas', $this->payload(3, 5, [[$this->simple, 1], [$this->double, 1]], 3) + ['notes' => 'Llegada tarde'],
            $this->authHeaders($this->guest));

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pendiente')
            ->assertJsonPath('data.nights', 2)
            ->assertJsonPath('data.subtotal', '230.00')   // (45 + 70) × 2 noches
            ->assertJsonPath('data.tax', '34.50')         // IVA 15 %
            ->assertJsonPath('data.total', '264.50')
            ->assertJsonCount(2, 'data.rooms')
            ->assertJsonPath('data.allowed_transitions', ['confirmada', 'cancelada']);

        // La 202 está en mantenimiento: la doble asignada tiene que ser la 201.
        $this->assertEqualsCanonicalizing(['101', '201'], array_column($response->json('data.rooms'), 'number'));
        $this->assertDatabaseHas('reservation_status_histories', ['reservation_id' => $response->json('data.id'), 'to_status' => 'pendiente']);

        Queue::assertPushed(SendReservationStatusNotification::class);
    }

    public function test_availability_reflects_existing_bookings(): void
    {
        $this->book($this->guest, 3, 6, [[$this->simple, 1]]);

        $response = $this->getJson('/api/disponibilidad?check_in='.$this->day(4).'&check_out='.$this->day(5), $this->authHeaders($this->guest))
            ->assertOk();

        $simple = collect($response->json('data'))->firstWhere('code', 'SIM');
        $double = collect($response->json('data'))->firstWhere('code', 'DOB');

        $this->assertSame(1, $simple['available_rooms']); // 2 simples − 1 reservada
        $this->assertSame(1, $double['available_rooms']); // 2 dobles − 1 en mantenimiento
        $this->assertSame(1, $double['total_rooms']);
    }

    public function test_overlapping_dates_are_rejected_but_back_to_back_stays_are_allowed(): void
    {
        $this->book($this->guest, 5, 8, [[$this->suite, 1]], 2);

        // Se cruza con la noche 7 → no hay suite libre.
        $this->postJson('/api/reservas', $this->payload(7, 9, [[$this->suite, 1]], 2), $this->authHeaders($this->guest2))
            ->assertUnprocessable()
            ->assertJsonPath('available', 0);
        $this->resetTenant();

        // Llega el mismo día en que el anterior sale (check-out 8 = check-in 8) → permitido.
        $this->postJson('/api/reservas', $this->payload(8, 10, [[$this->suite, 1]], 2), $this->authHeaders($this->guest2))
            ->assertCreated();
    }

    public function test_rooms_under_maintenance_are_never_assigned(): void
    {
        // Hay 2 dobles, pero la 202 está inactiva: pedir 2 no se puede.
        $this->postJson('/api/reservas', $this->payload(2, 3, [[$this->double, 2]], 2), $this->authHeaders($this->guest))
            ->assertUnprocessable()
            ->assertJsonPath('available', 1);
    }

    public function test_guests_cannot_exceed_room_capacity(): void
    {
        $this->postJson('/api/reservas', $this->payload(2, 3, [[$this->double, 1]], 3), $this->authHeaders($this->guest))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('guests');
    }

    public function test_a_failure_in_any_line_rolls_back_the_whole_reservation(): void
    {
        $response = $this->postJson('/api/reservas', $this->payload(2, 4, [[$this->simple, 1], [$this->suite, 2]], 1),
            $this->authHeaders($this->guest));

        $response->assertUnprocessable()->assertJsonPath('room_type_id', $this->suite->id);

        // Atomicidad: ni reserva, ni la simple que sí estaba libre.
        $this->assertDatabaseCount('reservations', 0);
        $this->assertDatabaseCount('reservation_rooms', 0);
    }

    public function test_date_validation(): void
    {
        $headers = $this->authHeaders($this->guest);

        $this->postJson('/api/reservas', $this->payload(-2, 1, [[$this->simple, 1]]), $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('check_in');

        $this->postJson('/api/reservas', $this->payload(4, 4, [[$this->simple, 1]]), $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('check_out');

        $this->postJson('/api/reservas', $this->payload(1, 40, [[$this->simple, 1]]), $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('check_out');
    }

    public function test_idempotency_key_prevents_duplicate_reservations(): void
    {
        $headers = $this->authHeaders($this->guest) + ['Idempotency-Key' => 'checkout-abc'];
        $payload = $this->payload(3, 4, [[$this->suite, 1]], 2);

        $first = $this->postJson('/api/reservas', $payload, $headers)->assertCreated();
        $this->resetTenant();
        $second = $this->postJson('/api/reservas', $payload, $headers)->assertOk(); // reintento del cliente

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_full_stay_pay_check_in_check_out(): void
    {
        Queue::fake();
        $id = $this->book($this->guest, 0, 2, [[$this->double, 1]], 2);

        $this->postJson("/api/reservas/{$id}/pago", ['card_token' => 'tok_visa'], $this->authHeaders($this->guest))
            ->assertOk()
            ->assertJsonPath('data.status', 'confirmada');
        Queue::assertPushed(GenerateReservationVoucher::class);
        $this->resetTenant();

        $this->putJson("/api/reservas/{$id}/estado", ['status' => 'en_curso', 'comment' => 'Llegó 15:10'], $this->authHeaders($this->reception))
            ->assertOk()->assertJsonPath('data.status', 'en_curso');
        $this->resetTenant();

        $this->travel(2)->days();

        $this->putJson("/api/reservas/{$id}/estado", ['status' => 'finalizada'], $this->authHeaders($this->reception))
            ->assertOk()
            ->assertJsonPath('data.status', 'finalizada')
            ->assertJsonPath('data.allowed_transitions', [])
            ->assertJsonCount(4, 'data.history');

        $reservation = Reservation::withoutGlobalScopes()->find($id);
        $this->assertNotNull($reservation->confirmed_at);
        $this->assertNotNull($reservation->checked_in_at);
        $this->assertNotNull($reservation->checked_out_at);
        $this->assertStringStartsWith('PAY-', $reservation->payment_reference);
    }

    public function test_check_in_is_not_allowed_before_the_arrival_date(): void
    {
        $id = $this->book($this->guest, 3, 5, [[$this->simple, 1]]);
        $this->postJson("/api/reservas/{$id}/pago", ['card_token' => 'tok_visa'], $this->authHeaders($this->guest))->assertOk();
        $this->resetTenant();

        $this->putJson("/api/reservas/{$id}/estado", ['status' => 'en_curso'], $this->authHeaders($this->reception))
            ->assertUnprocessable();

        $this->assertSame('confirmada', $this->statusOf($id));
    }

    public function test_invalid_transition_returns_409_and_changes_nothing(): void
    {
        $id = $this->book($this->guest, 0, 2, [[$this->simple, 1]]);

        // pendiente → en_curso salta el pago.
        $this->putJson("/api/reservas/{$id}/estado", ['status' => 'en_curso'], $this->authHeaders($this->reception))
            ->assertStatus(409)
            ->assertJsonPath('current_status', 'pendiente')
            ->assertJsonPath('allowed_transitions', ['confirmada', 'cancelada']);

        $this->assertSame('pendiente', $this->statusOf($id));
    }

    public function test_declined_payment_returns_402_and_reservation_stays_pending(): void
    {
        $id = $this->book($this->guest, 2, 3, [[$this->simple, 1]]);

        $this->postJson("/api/reservas/{$id}/pago", ['card_token' => 'tok_declined'], $this->authHeaders($this->guest))
            ->assertStatus(402);

        $this->assertDatabaseHas('reservations', ['id' => $id, 'status' => 'pendiente', 'confirmed_at' => null]);
    }

    public function test_a_reservation_cannot_be_paid_twice(): void
    {
        $id = $this->book($this->guest, 2, 3, [[$this->simple, 1]]);
        $headers = $this->authHeaders($this->guest);

        $this->postJson("/api/reservas/{$id}/pago", ['card_token' => 'tok_visa'], $headers)->assertOk();
        $this->resetTenant();
        $this->postJson("/api/reservas/{$id}/pago", ['card_token' => 'tok_visa'], $headers)->assertStatus(409);
    }

    public function test_cancelling_frees_the_rooms_for_those_dates(): void
    {
        $id = $this->book($this->guest, 5, 8, [[$this->suite, 1]], 2);

        $this->putJson("/api/reservas/{$id}/estado", ['status' => 'cancelada'], $this->authHeaders($this->guest))
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelada');
        $this->resetTenant();

        // La misma suite, mismas fechas, ahora sí está libre.
        $this->postJson('/api/reservas', $this->payload(5, 8, [[$this->suite, 1]], 2), $this->authHeaders($this->guest2))
            ->assertCreated();
    }

    public function test_early_check_out_releases_the_remaining_nights(): void
    {
        $id = $this->book($this->guest, 0, 4, [[$this->suite, 1]], 2);
        $this->postJson("/api/reservas/{$id}/pago", ['card_token' => 'tok_visa'], $this->authHeaders($this->guest))->assertOk();
        $this->resetTenant();
        $this->putJson("/api/reservas/{$id}/estado", ['status' => 'en_curso'], $this->authHeaders($this->reception))->assertOk();
        $this->resetTenant();

        $this->travel(1)->days(); // se va después de 1 noche en vez de 4

        $this->putJson("/api/reservas/{$id}/estado", ['status' => 'finalizada'], $this->authHeaders($this->reception))->assertOk();
        $this->resetTenant();

        $this->assertSame($this->day(0), ReservationRoom::withoutGlobalScopes()->where('reservation_id', $id)->value('check_out'));

        // Las noches que dejó libres se pueden vender de nuevo.
        $this->postJson('/api/reservas', $this->payload(0, 3, [[$this->suite, 1]], 2), $this->authHeaders($this->guest2))
            ->assertCreated();
    }

    public function test_unpaid_reservations_expire_and_release_rooms(): void
    {
        $pending = $this->book($this->guest, 5, 7, [[$this->suite, 1]], 2);
        $paid = $this->book($this->guest2, 5, 7, [[$this->simple, 1]]);
        $this->postJson("/api/reservas/{$paid}/pago", ['card_token' => 'tok_visa'], $this->authHeaders($this->guest2))->assertOk();
        $this->resetTenant();

        $this->travel(31)->minutes();
        $this->artisan('reservas:expirar')->expectsOutput('Reservas pendientes liberadas: 1')->assertSuccessful();
        $this->resetTenant();

        $this->assertSame('cancelada', $this->statusOf($pending));
        $this->assertSame('confirmada', $this->statusOf($paid));
        $this->assertDatabaseHas('reservation_status_histories', ['reservation_id' => $pending, 'to_status' => 'cancelada', 'user_id' => null]);
    }

    public function test_listing_can_be_filtered_by_status(): void
    {
        $this->book($this->guest, 2, 3, [[$this->simple, 1]]);
        $paid = $this->book($this->guest, 4, 5, [[$this->simple, 1]]);
        $this->postJson("/api/reservas/{$paid}/pago", ['card_token' => 'tok_visa'], $this->authHeaders($this->guest));
        $this->resetTenant();

        $this->getJson('/api/reservas?status=confirmada', $this->authHeaders($this->reception))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $paid);
    }
}
