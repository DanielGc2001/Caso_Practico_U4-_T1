<?php

namespace App\Http\Requests;

use App\Enums\ReservationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateReservationStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // la autorización fina la hace ReservationPolicy::updateStatus
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(ReservationStatus::class)],
            'comment' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function targetStatus(): ReservationStatus
    {
        return ReservationStatus::from($this->validated('status'));
    }
}
