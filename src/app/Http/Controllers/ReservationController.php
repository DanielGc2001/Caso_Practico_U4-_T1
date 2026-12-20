<?php

namespace App\Http\Controllers;

use App\Enums\ReservationStatus;
use App\Exceptions\Reservations\ReservationException;
use App\Models\Reservation;
use App\Services\ReservationService;
use App\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Vista web (Blade) del mismo flujo de reservas que expone la API.
 * Reutiliza el ReservationService: la lógica de negocio vive en un solo
 * lugar y los dos "frontends" (web por subdominio y API con JWT) la invocan.
 */
class ReservationController extends Controller
{
    public function __construct(private readonly ReservationService $reservations)
    {
    }

    public function index(Request $request, TenantManager $tenancy): View
    {
        $checkIn = $request->query('check_in', today()->toDateString());
        $checkOut = $request->query('check_out', today()->addDay()->toDateString());

        try {
            $availability = $this->reservations->availability($checkIn, $checkOut);
        } catch (ReservationException) {
            $availability = collect();
        }

        return view('reservations.index', [
            'tenant' => $tenancy->tenant(),
            'reservations' => Reservation::visibleTo($request->user())
                ->with(['stays.room', 'user'])
                ->orderByDesc('check_in')
                ->paginate(10),
            'availability' => $availability,
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'room_type_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10'],
            'guests' => ['required', 'integer', 'min:1', 'max:50'],
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
        ]);

        return $this->attempt(function () use ($request, $data) {
            $reservation = $this->reservations->placeReservation(
                $request->user(), $data['check_in'], $data['check_out'],
                [['room_type_id' => $data['room_type_id'], 'quantity' => $data['quantity']]],
                (int) $data['guests'],
            )['reservation'];

            return "Reserva {$reservation->code} creada. Total \${$reservation->total}.";
        });
    }

    public function pay(Request $request, Reservation $reservation): RedirectResponse
    {
        Gate::authorize('pay', $reservation);

        return $this->attempt(function () use ($request, $reservation) {
            $reservation = $this->reservations->pay($reservation, ['card_token' => 'tok_visa'], $request->user());

            return "Pago aprobado ({$reservation->payment_reference}).";
        });
    }

    public function updateStatus(Request $request, Reservation $reservation): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::enum(ReservationStatus::class)]]);
        $to = ReservationStatus::from($data['status']);

        Gate::authorize('updateStatus', [$reservation, $to]);

        return $this->attempt(function () use ($request, $reservation, $to) {
            $reservation = $this->reservations->changeStatus($reservation, $to, $request->user());

            return "Reserva {$reservation->code} → {$to->label()}.";
        });
    }

    /** Traduce los errores de negocio a mensajes en pantalla. */
    private function attempt(callable $action): RedirectResponse
    {
        try {
            return back()->with('status', $action());
        } catch (ReservationException $e) {
            return back()->withErrors(['reservation' => $e->getMessage()]);
        }
    }
}
