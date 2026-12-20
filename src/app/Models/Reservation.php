<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tenant_id', 'user_id', 'code', 'status', 'check_in', 'check_out', 'nights', 'guests',
    'subtotal', 'tax', 'total', 'notes', 'payment_reference', 'idempotency_key',
    'confirmed_at', 'checked_in_at', 'checked_out_at', 'cancelled_at',
])]
class Reservation extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'status' => 'pendiente',
    ];

    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'check_in' => 'date:Y-m-d',
            'check_out' => 'date:Y-m-d',
            'nights' => 'integer',
            'guests' => 'integer',
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'confirmed_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** Huésped titular de la reserva. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Detalle: una fila por habitación asignada. */
    public function stays(): HasMany
    {
        return $this->hasMany(ReservationRoom::class);
    }

    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'reservation_rooms')
            ->withPivot(['check_in', 'check_out', 'nightly_rate', 'nights', 'line_total', 'is_active'])
            ->withTimestamps();
    }

    public function history(): HasMany
    {
        return $this->hasMany(ReservationStatusHistory::class)->orderBy('id');
    }

    /** El personal ve todas las reservas del hotel; el huésped, solo las suyas. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->isStaff()) {
            $query->where('user_id', $user->id);
        }
    }
}
