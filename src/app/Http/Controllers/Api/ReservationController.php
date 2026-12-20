<?php

namespace App\Http\Controllers\Api;

use App\Enums\ReservationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\AvailabilityRequest;
use App\Http\Requests\PayReservationRequest;
use App\Http\Requests\StoreReservationRequest;
use App\Http\Requests\UpdateReservationStatusRequest;
use App\Http\Resources\ReservationResource;
use App\Models\Reservation;
use App\Services\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * API REST de reservas. El controlador solo coordina: valida (FormRequest),
 * autoriza (Policy) y delega la lógica transaccional al ReservationService,
 * que llega por inyección de dependencias desde el Service Container.
 */
class ReservationController extends Controller
{
    public function __construct(private readonly ReservationService $reservations)
    {
    }

    /** GET /api/disponibilidad?check_in=2026-12-20&check_out=2026-12-23 */
    public function availability(AvailabilityRequest $request): JsonResponse
    {
        return response()->json([
            'check_in' => $request->validated('check_in'),
            'check_out' => $request->validated('check_out'),
            'data' => $this->reservations->availability($request->validated('check_in'), $request->validated('check_out')),
        ]);
    }

    /** GET /api/reservas?status=confirmada&desde=2026-12-01&per_page=15 */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(ReservationStatus::class)],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $reservations = Reservation::query()
            ->visibleTo($request->user())
            ->with('user')
            ->withCount('stays')
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('desde'), fn ($q, $from) => $q->where('check_in', '>=', $from))
            ->orderBy('check_in')
            ->orderBy('id')
            ->paginate((int) $request->query('per_page', 15));

        return ReservationResource::collection($reservations);
    }

    /** POST /api/reservas — crea la transacción. Header opcional: Idempotency-Key. */
    public function store(StoreReservationRequest $request): JsonResponse
    {
        $result = $this->reservations->placeReservation(
            guest: $request->user(),
            checkIn: $request->validated('check_in'),
            checkOut: $request->validated('check_out'),
            rooms: $request->validated('rooms'),
            guests: (int) $request->validated('guests'),
            notes: $request->validated('notes'),
            idempotencyKey: $request->header('Idempotency-Key'),
        );

        return (new ReservationResource($result['reservation']))
            ->response()
            ->setStatusCode($result['created'] ? 201 : 200);
    }

    /** GET /api/reservas/{reservation} — detalle con habitaciones e historial. */
    public function show(Reservation $reservation): ReservationResource
    {
        Gate::authorize('view', $reservation);

        return new ReservationResource($reservation->load(['stays.room', 'stays.roomType', 'history.user', 'user']));
    }

    /** PUT /api/reservas/{reservation}/estado — check-in, check-out, cancelación... */
    public function updateStatus(UpdateReservationStatusRequest $request, Reservation $reservation): ReservationResource
    {
        $to = $request->targetStatus();
        Gate::authorize('updateStatus', [$reservation, $to]);

        return new ReservationResource(
            $this->reservations->changeStatus($reservation, $to, $request->user(), $request->validated('comment'))
        );
    }

    /** POST /api/reservas/{reservation}/pago — cobra con la pasarela inyectada. */
    public function pay(PayReservationRequest $request, Reservation $reservation): ReservationResource
    {
        Gate::authorize('pay', $reservation);

        return new ReservationResource($this->reservations->pay($reservation, $request->validated(), $request->user()));
    }
}
