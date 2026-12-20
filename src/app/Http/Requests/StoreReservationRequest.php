<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación del payload JSON de una reserva:
 *
 * {
 *   "check_in": "2026-12-20",
 *   "check_out": "2026-12-23",
 *   "guests": 3,
 *   "rooms": [ { "room_type_id": 2, "quantity": 1 }, { "room_type_id": 1, "quantity": 1 } ],
 *   "notes": "Llegada tarde"
 * }
 *
 * La existencia del tipo de habitación se valida en el servicio (dentro de la
 * transacción y filtrada por hotel), no con la regla "exists", para no revelar
 * si un id pertenece a otro hotel.
 */
class StoreReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'guests' => ['required', 'integer', 'min:1', 'max:50'],
            'rooms' => ['required', 'array', 'min:1', 'max:10'],
            'rooms.*.room_type_id' => ['required', 'integer', 'min:1'],
            'rooms.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'check_in.after_or_equal' => 'La fecha de llegada no puede estar en el pasado.',
            'check_out.after' => 'La fecha de salida debe ser posterior a la de llegada.',
            'rooms.required' => 'La reserva debe incluir al menos una habitación.',
        ];
    }
}
