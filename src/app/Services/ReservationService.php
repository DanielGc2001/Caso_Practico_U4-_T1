<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Enums\ReservationStatus;
use App\Exceptions\Reservations\InvalidBookingException;
use App\Exceptions\Reservations\InvalidStatusTransitionException;
use App\Exceptions\Reservations\NoAvailabilityException;
use App\Exceptions\Reservations\PaymentDeclinedException;
use App\Jobs\GenerateReservationVoucher;
use App\Jobs\SendReservationStatusNotification;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Motor transaccional del flujo de reservas de hotel.
 *
 * Toda operación que cambia datos corre dentro de DB::transaction(): si algo
 * falla (sin disponibilidad, pago rechazado, transición inválida) PostgreSQL
 * hace ROLLBACK y nada queda a medias.
 *
 * Concurrencia (el problema clásico de la "doble reserva"):
 *   1. Las habitaciones del tipo pedido se bloquean con SELECT ... FOR UPDATE:
 *      dos huéspedes que reservan la última habitación a la vez quedan en fila.
 *   2. La disponibilidad se calcula con los datos ya bloqueados.
 *   3. Última barrera: la restricción EXCLUDE de PostgreSQL rechaza cualquier
 *      ocupación que se cruce en fechas con otra activa de la misma habitación.
 */
class ReservationService
{
    private const TRANSACTION_ATTEMPTS = 3; // reintentos ante deadlock
    private const EXCLUSION_VIOLATION = '23P01'; // SQLSTATE de PostgreSQL

    public function __construct(private readonly PaymentGateway $payments)
    {
    }

    /**
     * Disponibilidad por tipo de habitación para un rango de fechas.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function availability(string $checkIn, string $checkOut): Collection
    {
        [$in, $out, $nights] = $this->stay($checkIn, $checkOut);

        return RoomType::active()
            ->withCount(['rooms as total_rooms' => fn ($q) => $q->where('is_active', true)])
            ->withCount(['rooms as available_rooms' => fn ($q) => $q->availableBetween($in, $out)])
            ->orderBy('nightly_rate')
            ->get()
            ->map(fn (RoomType $type) => [
                'room_type_id' => $type->id,
                'code' => $type->code,
                'name' => $type->name,
                'capacity' => $type->capacity,
                'nightly_rate' => $type->nightly_rate,
                'nights' => $nights,
                'stay_subtotal' => $this->money($this->cents($type->nightly_rate) * $nights),
                'total_rooms' => $type->total_rooms,
                'available_rooms' => $type->available_rooms,
            ]);
    }

    /**
     * Crea una reserva "pendiente" y asigna habitaciones concretas.
     *
     * @param  list<array{room_type_id: int, quantity: int}>  $rooms
     * @return array{reservation: Reservation, created: bool} created=false si se reutilizó una reserva por Idempotency-Key
     */
    public function placeReservation(
        User $guest,
        string $checkIn,
        string $checkOut,
        array $rooms,
        int $guests,
        ?string $notes = null,
        ?string $idempotencyKey = null,
    ): array {
        $lines = $this->mergeLines($rooms);

        try {
            return $this->createInTransaction($guest, $checkIn, $checkOut, $lines, $guests, $notes, $idempotencyKey);
        } catch (UniqueConstraintViolationException $e) {
            // Dos peticiones simultáneas con el mismo Idempotency-Key: la segunda recibe la reserva de la primera.
            $existing = $idempotencyKey !== null ? Reservation::where('idempotency_key', $idempotencyKey)->first() : null;
            if (! $existing) {
                throw $e;
            }

            return ['reservation' => $this->load($existing), 'created' => false];
        } catch (QueryException $e) {
            // La restricción EXCLUDE de PostgreSQL detectó un cruce de fechas.
            if ($e->getCode() === self::EXCLUSION_VIOLATION) {
                throw new NoAvailabilityException();
            }
            throw $e;
        }
    }

    /**
     * @param  Collection<int, int>  $lines  room_type_id => cantidad
     * @return array{reservation: Reservation, created: bool}
     */
    private function createInTransaction(
        User $guest, string $checkIn, string $checkOut, Collection $lines, int $guests, ?string $notes, ?string $idempotencyKey,
    ): array {
        [$in, $out, $nights] = $this->stay($checkIn, $checkOut);

        return DB::transaction(function () use ($guest, $in, $out, $nights, $lines, $guests, $notes, $idempotencyKey) {
            if ($idempotencyKey !== null) {
                $existing = Reservation::where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return ['reservation' => $this->load($existing), 'created' => false];
                }
            }

            // 1) Tipos de habitación del hotel actual (el global scope del tenant filtra los de otros hoteles).
            $types = RoomType::active()->whereIn('id', $lines->keys())->get()->keyBy('id');

            $capacity = 0;
            foreach ($lines as $typeId => $quantity) {
                $type = $types->get($typeId)
                    ?? throw new InvalidBookingException("El tipo de habitación #{$typeId} no existe o no está disponible.");
                $capacity += $type->capacity * $quantity;
            }

            if ($guests > $capacity) {
                throw new InvalidBookingException("Las habitaciones elegidas admiten {$capacity} huéspedes y la reserva indica {$guests}.", 'guests');
            }

            // 2) Bloqueo + asignación de habitaciones concretas, tipo por tipo (siempre en el mismo orden).
            $assigned = collect();
            foreach ($lines as $typeId => $quantity) {
                $type = $types->get($typeId);

                $lockedIds = Room::where('room_type_id', $typeId)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->pluck('id');

                $free = Room::whereIn('id', $lockedIds)
                    ->availableBetween($in, $out)
                    ->orderBy('number')
                    ->get();

                if ($free->count() < $quantity) {
                    throw new NoAvailabilityException($type, $quantity, $free->count());
                }

                $free->take($quantity)->each(fn (Room $room) => $assigned->push([$room, $type]));
            }

            // 3) Cabecera con totales (aritmética en centavos).
            $subtotalCents = $assigned->sum(fn ($pair) => $this->cents($pair[1]->nightly_rate) * $nights);
            $taxCents = (int) round($subtotalCents * (float) config('reservations.tax_rate'));

            $reservation = Reservation::create([
                'user_id' => $guest->id,
                'status' => ReservationStatus::Pendiente,
                'check_in' => $in,
                'check_out' => $out,
                'nights' => $nights,
                'guests' => $guests,
                'subtotal' => $this->money($subtotalCents),
                'tax' => $this->money($taxCents),
                'total' => $this->money($subtotalCents + $taxCents),
                'notes' => $notes,
                'idempotency_key' => $idempotencyKey,
            ]);
            $reservation->update(['code' => sprintf('RES-%s-%05d', now()->format('Ymd'), $reservation->id)]);

            // 4) Detalle: una ocupación por habitación (tabla puente). Aquí actúa la restricción EXCLUDE.
            foreach ($assigned as [$room, $type]) {
                $reservation->stays()->create([
                    'room_id' => $room->id,
                    'room_type_id' => $type->id,
                    'check_in' => $in,
                    'check_out' => $out,
                    'nightly_rate' => $type->nightly_rate,
                    'nights' => $nights,
                    'line_total' => $this->money($this->cents($type->nightly_rate) * $nights),
                    'is_active' => true,
                ]);
            }

            $this->recordHistory($reservation, null, ReservationStatus::Pendiente, $guest, 'Reserva creada');

            // 5) Notificación asíncrona: solo se encola si la transacción hace COMMIT.
            SendReservationStatusNotification::dispatch($reservation->id, $reservation->tenant_id)->afterCommit();

            return ['reservation' => $this->load($reservation), 'created' => true];
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Cobra la reserva con la pasarela inyectada: pendiente → confirmada.
     *
     * @param  array<string, mixed>  $paymentData
     */
    public function pay(Reservation $reservation, array $paymentData, User $actor): Reservation
    {
        return DB::transaction(function () use ($reservation, $paymentData, $actor) {
            // El bloqueo impide cobrar dos veces la misma reserva si llegan dos peticiones a la vez.
            $reservation = Reservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();

            if ($reservation->status !== ReservationStatus::Pendiente) {
                throw new InvalidStatusTransitionException($reservation->status, ReservationStatus::Confirmada);
            }

            $result = $this->payments->charge($reservation, $paymentData);

            if (! $result->approved) {
                throw new PaymentDeclinedException($result->message ?? 'Pago rechazado.');
            }

            $reservation->forceFill([
                'status' => ReservationStatus::Confirmada,
                'payment_reference' => $result->reference,
                'confirmed_at' => now(),
            ])->save();

            $this->recordHistory($reservation, ReservationStatus::Pendiente, ReservationStatus::Confirmada, $actor, "Pago aprobado ({$result->reference})");

            SendReservationStatusNotification::dispatch($reservation->id, $reservation->tenant_id)->afterCommit();
            GenerateReservationVoucher::dispatch($reservation->id, $reservation->tenant_id)->afterCommit();

            return $this->load($reservation);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Avanza (o cancela) la reserva respetando la máquina de estados
     * y las reglas de la estadía.
     */
    public function changeStatus(Reservation $reservation, ReservationStatus $to, ?User $actor, ?string $comment = null): Reservation
    {
        return DB::transaction(function () use ($reservation, $to, $actor, $comment) {
            $reservation = Reservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            $from = $reservation->status;

            if (! $from->canTransitionTo($to)) {
                throw new InvalidStatusTransitionException($from, $to);
            }

            $today = CarbonImmutable::today();
            $reservation->status = $to;

            match ($to) {
                // Pago en recepción (efectivo / transferencia) registrado por el personal.
                ReservationStatus::Confirmada => $reservation->forceFill([
                    'confirmed_at' => now(),
                    'payment_reference' => $reservation->payment_reference ?? 'RECEPCION',
                ]),
                ReservationStatus::EnCurso => $this->checkIn($reservation, $today),
                ReservationStatus::Finalizada => $this->checkOut($reservation, $today),
                ReservationStatus::Cancelada => $this->releaseRooms($reservation),
                default => null,
            };

            $reservation->save();
            $this->recordHistory($reservation, $from, $to, $actor, $comment);

            SendReservationStatusNotification::dispatch($reservation->id, $reservation->tenant_id)->afterCommit();
            if ($to === ReservationStatus::Confirmada) {
                GenerateReservationVoucher::dispatch($reservation->id, $reservation->tenant_id)->afterCommit();
            }

            return $this->load($reservation);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Libera las reservas pendientes que no se pagaron a tiempo, para que
     * esas habitaciones vuelvan a ofrecerse. Lo ejecuta el scheduler.
     */
    public function expirePending(int $minutes): int
    {
        $expired = 0;

        Reservation::withoutGlobalScopes()
            ->where('status', ReservationStatus::Pendiente->value)
            ->where('created_at', '<', now()->subMinutes($minutes))
            ->orderBy('id')
            ->each(function (Reservation $reservation) use ($minutes, &$expired) {
                // El comando corre fuera de cualquier request: se fija el tenant de cada reserva.
                app(\App\Tenancy\TenantManager::class)->setTenant($reservation->tenant);
                $this->changeStatus($reservation, ReservationStatus::Cancelada, null, "Expirada: sin pago en {$minutes} minutos");
                $expired++;
            });

        return $expired;
    }

    private function checkIn(Reservation $reservation, CarbonImmutable $today): void
    {
        if ($today->lt($reservation->check_in)) {
            throw new InvalidBookingException("El check-in solo puede hacerse desde el {$reservation->check_in->format('Y-m-d')}.", 'status');
        }
        if ($today->gte($reservation->check_out)) {
            throw new InvalidBookingException('La fecha de salida ya pasó; la reserva no puede iniciar.', 'status');
        }

        $reservation->checked_in_at = now();
    }

    /** Check-out. Si el huésped sale antes, las noches restantes vuelven a estar disponibles. */
    private function checkOut(Reservation $reservation, CarbonImmutable $today): void
    {
        $reservation->checked_out_at = now();

        $releaseFrom = $today->max($reservation->check_in->toImmutable()->addDay());
        if ($releaseFrom->lt($reservation->check_out)) {
            $reservation->stays()->update(['check_out' => $releaseFrom->toDateString()]);
        }
    }

    /** Cancelación: las habitaciones vuelven a quedar libres en esas fechas. */
    private function releaseRooms(Reservation $reservation): void
    {
        $reservation->cancelled_at = now();
        $reservation->stays()->update(['is_active' => false]);
    }

    private function recordHistory(Reservation $reservation, ?ReservationStatus $from, ReservationStatus $to, ?User $actor, ?string $comment): void
    {
        $reservation->history()->create([
            'tenant_id' => $reservation->tenant_id,
            'from_status' => $from,
            'to_status' => $to,
            'user_id' => $actor?->id,
            'comment' => $comment,
        ]);
    }

    /**
     * Normaliza y valida el rango de la estadía.
     *
     * @return array{0: string, 1: string, 2: int} [check_in, check_out, noches]
     */
    private function stay(string $checkIn, string $checkOut): array
    {
        $in = CarbonImmutable::parse($checkIn)->startOfDay();
        $out = CarbonImmutable::parse($checkOut)->startOfDay();
        $nights = (int) $in->diffInDays($out, false);

        if ($nights < 1) {
            throw new InvalidBookingException('La fecha de salida debe ser posterior a la de llegada.', 'check_out');
        }
        if ($nights > (int) config('reservations.max_nights')) {
            throw new InvalidBookingException('La estadía máxima es de '.config('reservations.max_nights').' noches.', 'check_out');
        }

        return [$in->toDateString(), $out->toDateString(), $nights];
    }

    /**
     * Agrupa líneas repetidas del mismo tipo: [{tipo 1, 1}, {tipo 1, 2}] → [1 => 3].
     *
     * @return Collection<int, int>
     */
    private function mergeLines(array $rooms): Collection
    {
        return collect($rooms)
            ->groupBy(fn ($line) => (int) $line['room_type_id'])
            ->map(fn ($group) => (int) $group->sum('quantity'))
            ->sortKeys();
    }

    private function load(Reservation $reservation): Reservation
    {
        return $reservation->fresh(['stays.room', 'stays.roomType', 'history.user', 'user']);
    }

    /** Aritmética en centavos (enteros) para no arrastrar errores de punto flotante. */
    private function cents(string|float|int $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
