<?php

namespace App\Http\Controllers\Api;

use App\Auth\JwtService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(private readonly JwtService $jwt)
    {
    }

    /** POST /api/auth/login → emite el JWT con sub, tid (tenant) y role. */
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::with('tenant')->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return response()->json(['message' => 'Credenciales incorrectas.'], 401);
        }

        if (! $user->tenant) {
            return response()->json(['message' => 'El usuario no pertenece a ningún hotel.'], 403);
        }

        $issued = $this->jwt->issue($user);

        return response()->json([
            'access_token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_in' => $issued['expires_at'] - now()->getTimestamp(),
            'user' => $this->userPayload($user),
        ]);
    }

    /** GET /api/auth/me */
    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user()->load('tenant'))]);
    }

    /** POST /api/auth/logout → revoca el token actual (lista negra por jti). */
    public function logout(Request $request): JsonResponse
    {
        $this->jwt->revoke($request->attributes->get('jwt_claims'));

        return response()->json(['message' => 'Sesión cerrada. El token fue revocado.']);
    }

    /** @return array<string, mixed> */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role?->value,
            'hotel' => ['id' => $user->tenant->id, 'slug' => $user->tenant->slug, 'name' => $user->tenant->name],
        ];
    }
}
