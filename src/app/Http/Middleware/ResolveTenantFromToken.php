<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aislamiento multitenant para la API.
 *
 * Toma el tenant del claim "tid" del JWT (nunca de un parámetro que el
 * cliente pueda manipular) y lo inyecta en el TenantManager. Desde ese
 * momento el global scope de BelongsToTenant añade
 * "WHERE tenant_id = ?" a todas las consultas Eloquent del request.
 *
 * Si el cliente envía el header X-Tenant (slug) y no coincide con el
 * tenant del token, la petición se rechaza con 403.
 */
class ResolveTenantFromToken
{
    public function __construct(private readonly TenantManager $tenancy)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $claims = $request->attributes->get('jwt_claims');
        $tenant = $claims ? Tenant::find($claims['tid'] ?? null) : null;

        if (! $tenant) {
            return response()->json(['message' => 'No se pudo determinar el hotel (tenant) del token.'], Response::HTTP_FORBIDDEN);
        }

        $requested = $request->header('X-Tenant');
        if ($requested !== null && $requested !== $tenant->slug) {
            return response()->json(['message' => 'El token no tiene acceso al hotel solicitado.'], Response::HTTP_FORBIDDEN);
        }

        $this->tenancy->setTenant($tenant);

        $response = $next($request);
        $response->headers->set('X-Tenant', $tenant->slug);

        return $response;
    }
}
