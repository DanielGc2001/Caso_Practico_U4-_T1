<?php

use App\Http\Middleware\AuthenticateJwt;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\ResolveTenantFromToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Detrás de Nginx (red interna de Docker): confiar en sus cabeceras X-Forwarded-*.
        $middleware->trustProxies(at: '*');

        // Web: tenant por subdominio ({slug}.localhost).
        $middleware->appendToGroup('web', ResolveTenant::class);

        // API: tenant por token JWT.
        $middleware->alias([
            'auth.jwt' => AuthenticateJwt::class,
            'tenant.api' => ResolveTenantFromToken::class,
            'role' => EnsureUserHasRole::class,
        ]);

        // IMPORTANTE para el aislamiento: el route-model binding ({order}, {product})
        // debe resolverse DESPUÉS de fijar el tenant; si no, Order::find() se ejecutaría
        // sin el filtro tenant_id y se podría cargar un pedido de otra empresa.
        // (Corrige también la parte web: antes ResolveTenant corría después del binding
        // y un usuario de Acme podía editar /projects/{id} de Globex.)
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveTenant::class,
        );
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: ResolveTenantFromToken::class,
        );
        $middleware->prependToPriorityList(
            before: ResolveTenantFromToken::class,
            prepend: AuthenticateJwt::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Respuestas uniformes en la API. El 404 no revela si el recurso existe en otra empresa.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Recurso no encontrado.'], 404);
            }
        });
        $exceptions->render(function (AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'No tienes permisos para esta acción.'], 403);
            }
        });
    })->create();
