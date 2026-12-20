<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Emisión y validación de JSON Web Tokens firmados con HMAC-SHA256.
 *
 * Estructura: base64url(header) . base64url(payload) . base64url(firma)
 *
 * Claims propios del SaaS:
 *   sub  → id del usuario
 *   tid  → id del tenant (empresa) → base del aislamiento multitenant
 *   role → rol del usuario         → base de la autorización (RBAC)
 *
 * Arquitectura sin estado: el servidor no guarda sesiones; toda la
 * identidad viaja firmada en el header Authorization: Bearer <token>.
 */
class JwtService
{
    private const ALG = 'HS256';

    public function __construct(
        private readonly string $secret,
        private readonly int $ttlMinutes,
        private readonly string $issuer,
    ) {
        if ($this->secret === '') {
            throw new \RuntimeException('JWT secret no configurado (JWT_SECRET o APP_KEY).');
        }
    }

    /**
     * @return array{token: string, expires_at: int}
     */
    public function issue(User $user): array
    {
        $now = now()->getTimestamp();
        $exp = $now + $this->ttlMinutes * 60;

        $payload = [
            'iss' => $this->issuer,
            'sub' => (string) $user->id,
            'tid' => $user->tenant_id,
            'role' => $user->role?->value,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $exp,
            'jti' => (string) Str::uuid(),
        ];

        return ['token' => $this->encode($payload), 'expires_at' => $exp];
    }

    /**
     * Valida firma, emisor, vigencia y revocación. Devuelve los claims.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidTokenException
     */
    public function decode(string $token): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new InvalidTokenException('Token mal formado.');
        }

        [$h64, $p64, $s64] = $parts;
        $header = json_decode($this->b64Decode($h64), true);
        $payload = json_decode($this->b64Decode($p64), true);

        if (! is_array($header) || ! is_array($payload)) {
            throw new InvalidTokenException('Token mal formado.');
        }

        // Se fija el algoritmo esperado: evita el ataque "alg: none".
        if (($header['alg'] ?? null) !== self::ALG) {
            throw new InvalidTokenException('Algoritmo de firma no permitido.');
        }

        $expected = $this->sign("$h64.$p64");
        if (! hash_equals($expected, $this->b64Decode($s64))) {
            throw new InvalidTokenException('Firma inválida.');
        }

        $now = now()->getTimestamp();
        if (($payload['iss'] ?? null) !== $this->issuer) {
            throw new InvalidTokenException('Emisor no válido.');
        }
        if (($payload['nbf'] ?? 0) > $now) {
            throw new InvalidTokenException('Token aún no válido.');
        }
        if (($payload['exp'] ?? 0) < $now) {
            throw new InvalidTokenException('Token expirado.');
        }
        if (isset($payload['jti']) && Cache::has($this->revocationKey($payload['jti']))) {
            throw new InvalidTokenException('Token revocado.');
        }

        return $payload;
    }

    /** Logout: el jti queda en lista negra hasta que el token expire. */
    public function revoke(array $claims): void
    {
        $ttl = max(1, ($claims['exp'] ?? now()->getTimestamp()) - now()->getTimestamp());
        Cache::put($this->revocationKey($claims['jti']), true, $ttl);
    }

    private function encode(array $payload): string
    {
        $h64 = $this->b64Encode(json_encode(['alg' => self::ALG, 'typ' => 'JWT']));
        $p64 = $this->b64Encode(json_encode($payload));

        return "$h64.$p64.".$this->b64Encode($this->sign("$h64.$p64"));
    }

    private function sign(string $data): string
    {
        return hash_hmac('sha256', $data, $this->secret, true);
    }

    private function revocationKey(string $jti): string
    {
        return "jwt:revoked:$jti";
    }

    private function b64Encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function b64Decode(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/'), true);
    }
}
