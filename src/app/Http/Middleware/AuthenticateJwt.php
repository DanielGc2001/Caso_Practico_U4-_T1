<?php

namespace App\Http\Middleware;

use App\Auth\InvalidTokenException;
use App\Auth\JwtService;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Seguridad capa 1 — Autenticación: "¿Quién eres?"
 *
 * 1. Extrae el JWT del header Authorization: Bearer <token>.
 * 2. Valida la firma, el emisor y la vigencia.
 * 3. Carga el usuario y comprueba que siga perteneciendo al tenant del token.
 * 4. Deja los claims en el request para los siguientes middlewares.
 *
 * Cualquier fallo corta la petición con 401 antes de llegar al controlador.
 */
class AuthenticateJwt
{
    public function __construct(private readonly JwtService $jwt)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            return $this->unauthorized('Falta el token de acceso (Authorization: Bearer).');
        }

        try {
            $claims = $this->jwt->decode($token);
        } catch (InvalidTokenException $e) {
            return $this->unauthorized($e->getMessage());
        }

        $user = User::find($claims['sub'] ?? null);

        // El usuario pudo ser eliminado o movido de hotel después de emitir el token.
        if (! $user || (int) $user->tenant_id !== (int) ($claims['tid'] ?? 0)) {
            return $this->unauthorized('El token no corresponde a un usuario válido.');
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('jwt_claims', $claims);

        return $next($request);
    }

    private function unauthorized(string $message): Response
    {
        return response()->json(['message' => $message], Response::HTTP_UNAUTHORIZED, [
            'WWW-Authenticate' => 'Bearer',
        ]);
    }
}
