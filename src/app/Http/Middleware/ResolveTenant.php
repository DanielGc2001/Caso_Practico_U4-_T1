<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resuelve el tenant a partir del subdominio y lo fija en el TenantManager.
 *
 * - `localhost` (sin subdominio): dominio central (welcome, registro de organización).
 * - `{slug}.localhost`: contexto del tenant; un usuario autenticado de otro
 *   tenant es redirigido a su propio subdominio.
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $slug = str_contains($host, '.') ? explode('.', $host)[0] : null;

        if ($slug === null) {
            // Dominio central: el dashboard redirige al subdominio desde el controlador.
            return $next($request);
        }

        $tenant = Tenant::where('slug', $slug)->firstOrFail();
        app(TenantManager::class)->setTenant($tenant);

        // Usuario autenticado perteneciente a otro tenant → su propio subdominio.
        if ($request->user() && $request->user()->tenant_id !== $tenant->id && $request->user()->tenant) {
            return redirect()->to($request->user()->tenant->url($request, $request->getRequestUri()));
        }

        return $next($request);
    }
}
