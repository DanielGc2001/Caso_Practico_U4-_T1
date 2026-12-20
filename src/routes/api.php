<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\ReservationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API REST sin estado (prefijo /api)
|--------------------------------------------------------------------------
|
| Cadena de middlewares de las rutas protegidas:
|
|   Request ─► auth.jwt ─► tenant.api ─► [role:...] ─► Controller
|              (401)        (403)          (403)
|
| auth.jwt   → valida el JWT y autentica al usuario            (¿quién eres?)
| tenant.api → inyecta el hotel del token en el ORM             (¿de qué hotel?)
| role:x     → verifica el rol del usuario                      (¿qué puedes hacer?)
|
*/

// Sonda de salud para Docker (sin autenticación): verifica PostgreSQL y Redis.
Route::get('health', HealthController::class)->name('api.health');

Route::post('auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('api.auth.login');

Route::middleware(['auth.jwt', 'tenant.api', 'throttle:api'])->name('api.')->group(function () {
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

    // Catálogo del hotel
    Route::get('tipos-habitacion', [CatalogController::class, 'roomTypes'])->name('tipos.index');
    Route::get('disponibilidad', [ReservationController::class, 'availability'])->name('disponibilidad');

    Route::middleware('role:admin,recepcionista')->group(function () {
        Route::get('habitaciones', [CatalogController::class, 'rooms'])->name('habitaciones.index');
    });

    Route::middleware('role:admin')->group(function () {
        Route::post('tipos-habitacion', [CatalogController::class, 'storeRoomType'])->name('tipos.store');
        Route::patch('tipos-habitacion/{roomType}', [CatalogController::class, 'updateRoomType'])->name('tipos.update');
        Route::post('habitaciones', [CatalogController::class, 'storeRoom'])->name('habitaciones.store');
        Route::patch('habitaciones/{room}', [CatalogController::class, 'updateRoom'])->name('habitaciones.update');
    });

    // Flujo de reservas
    Route::get('reservas', [ReservationController::class, 'index'])->name('reservas.index');
    Route::post('reservas', [ReservationController::class, 'store'])->name('reservas.store');
    Route::get('reservas/{reservation}', [ReservationController::class, 'show'])->name('reservas.show');
    Route::put('reservas/{reservation}/estado', [ReservationController::class, 'updateStatus'])->name('reservas.estado');
    Route::post('reservas/{reservation}/pago', [ReservationController::class, 'pay'])->name('reservas.pago');
});
