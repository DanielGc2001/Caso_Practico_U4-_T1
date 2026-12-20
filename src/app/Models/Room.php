<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['tenant_id', 'room_type_id', 'number', 'floor', 'is_active'])]
class Room extends Model
{
    use BelongsToTenant;

    protected function casts(): array
    {
        return [
            'floor' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function stays(): HasMany
    {
        return $this->hasMany(ReservationRoom::class);
    }

    /** Relación N:M con reservas a través de la tabla puente reservation_rooms. */
    public function reservations(): BelongsToMany
    {
        return $this->belongsToMany(Reservation::class, 'reservation_rooms')
            ->withPivot(['check_in', 'check_out', 'nightly_rate', 'nights', 'line_total', 'is_active'])
            ->withTimestamps();
    }

    /**
     * Habitaciones libres en el rango [checkIn, checkOut): no tienen ninguna
     * ocupación activa que se cruce. Dos rangos se cruzan cuando
     * inicio_A < fin_B y inicio_B < fin_A (la salida de uno puede ser la entrada de otro).
     */
    public function scopeAvailableBetween(Builder $query, string $checkIn, string $checkOut): void
    {
        $query->where('rooms.is_active', true)
            ->whereNotExists(function ($sub) use ($checkIn, $checkOut) {
                $sub->selectRaw('1')
                    ->from('reservation_rooms')
                    ->whereColumn('reservation_rooms.room_id', 'rooms.id')
                    ->where('reservation_rooms.is_active', true)
                    ->where('reservation_rooms.check_in', '<', $checkOut)
                    ->where('reservation_rooms.check_out', '>', $checkIn);
            });
    }
}
