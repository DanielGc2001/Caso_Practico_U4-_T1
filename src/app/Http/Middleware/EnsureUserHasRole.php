<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seguridad capa 2 — Autorización: "¿Qué puedes hacer?"
 *
 * Uso en rutas: ->middleware('role:admin') o ->middleware('role:admin,operador')
 * Si el rol del usuario no está en la lista, responde 403 Forbidden.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasRole(...$roles)) {
            return response()->json([
                'message' => 'No tienes permisos para esta acción.',
                'required_roles' => $roles,
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
