<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'tenant_id', 'reservation_id', 'room_id', 'room_type_id', 'check_in', 'check_out',
    'nightly_rate', 'nights', 'line_total', 'is_active',
])]
class ReservationRoom extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            // Sin cast de fecha: se guarda 'YYYY-MM-DD' tal cual, para que la comparación
            // de rangos (check_in < salida AND check_out > llegada) sea exacta en cualquier motor.
            'nightly_rate' => 'decimal:2',
            'nights' => 'integer',
            'line_total' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }
}
