<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PayReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Nunca se reciben números de tarjeta: solo el token que entrega la pasarela al frontend.
            'card_token' => ['required', 'string', 'max:100'],
        ];
    }
}
