<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoomRequest;
use App\Http\Requests\StoreRoomTypeRequest;
use App\Http\Resources\RoomResource;
use App\Http\Resources\RoomTypeResource;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Catálogo del hotel: tipos de habitación y habitaciones físicas.
 * Lectura para todos los roles; escritura solo admin (middleware role:admin).
 */
class CatalogController extends Controller
{
    /** GET /api/tipos-habitacion */
    public function roomTypes(Request $request): AnonymousResourceCollection
    {
        $types = RoomType::query()
            ->when(! $request->user()->isStaff(), fn ($q) => $q->active())
            ->withCount('rooms')
            ->orderBy('nightly_rate')
            ->get();

        return RoomTypeResource::collection($types);
    }

    /** POST /api/tipos-habitacion — tenant_id lo asigna BelongsToTenant desde el token. */
    public function storeRoomType(StoreRoomTypeRequest $request): RoomTypeResource
    {
        return new RoomTypeResource(RoomType::create($request->validated()));
    }

    /** PATCH /api/tipos-habitacion/{roomType} */
    public function updateRoomType(StoreRoomTypeRequest $request, RoomType $roomType): RoomTypeResource
    {
        $roomType->update($request->validated());

        return new RoomTypeResource($roomType);
    }

    /** GET /api/habitaciones — inventario físico (solo personal). */
    public function rooms(): AnonymousResourceCollection
    {
        return RoomResource::collection(Room::with('roomType')->orderBy('number')->get());
    }

    /** POST /api/habitaciones */
    public function storeRoom(StoreRoomRequest $request): RoomResource
    {
        return new RoomResource(Room::create($request->validated())->load('roomType'));
    }

    /** PATCH /api/habitaciones/{room} — p. ej. is_active=false para mantenimiento. */
    public function updateRoom(StoreRoomRequest $request, Room $room): RoomResource
    {
        $room->update($request->validated());

        return new RoomResource($room->load('roomType'));
    }
}
