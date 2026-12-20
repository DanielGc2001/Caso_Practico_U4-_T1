<?php

namespace App\Providers;

use App\Auth\JwtService;
use App\Contracts\PaymentGateway;
use App\Services\Payments\FakePaymentGateway;
use App\Services\ReservationService;
use App\Tenancy\TenantManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Service Container: aquí se decide QUÉ implementación recibe cada clase
     * que la pide por constructor (inyección de dependencias).
     */
    public function register(): void
    {
        $this->app->singleton(TenantManager::class);

        $this->app->singleton(JwtService::class, fn ($app) => new JwtService(
            secret: (string) config('jwt.secret'),
            ttlMinutes: (int) config('jwt.ttl'),
            issuer: (string) config('jwt.issuer'),
        ));

        // Cambiar de pasarela = cambiar esta línea. El ReservationService no se entera.
        $this->app->bind(PaymentGateway::class, FakePaymentGateway::class);

        // scoped: una instancia por request (o por job en la cola).
        $this->app->scoped(ReservationService::class);
    }

    public function boot(): void
    {
        // Límite de peticiones por usuario autenticado (o IP) para proteger la API.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // Anti fuerza bruta en el login: 5 intentos por minuto por email+IP.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()));

        if (app()->isLocal()) {
            DB::listen(function (QueryExecuted $query) {
                Log::info("[{$query->time}ms] ".$query->toRawSql());
            });
        }
    }
}
