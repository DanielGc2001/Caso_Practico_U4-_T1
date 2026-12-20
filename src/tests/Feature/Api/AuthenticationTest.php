<?php

namespace Tests\Feature\Api;

use App\Auth\JwtService;

/**
 * Capa 1 — Autenticación con JWT (middleware auth.jwt).
 */
class AuthenticationTest extends ApiTestCase
{
    public function test_login_returns_a_jwt_with_hotel_and_role_claims(): void
    {
        $response = $this->postJson('/api/auth/login', ['email' => 'hugo@andes.test', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.role', 'huesped')
            ->assertJsonPath('user.hotel.slug', 'andes');

        $claims = app(JwtService::class)->decode($response->json('access_token'));

        $this->assertSame((string) $this->guest->id, $claims['sub']);
        $this->assertSame($this->andes->id, $claims['tid']);
        $this->assertSame('huesped', $claims['role']);
    }

    public function test_login_with_wrong_password_is_rejected(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'hugo@andes.test', 'password' => 'incorrecta'])
            ->assertUnauthorized();
    }

    public function test_protected_route_without_token_returns_401(): void
    {
        $this->getJson('/api/reservas')
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Bearer');
    }

    public function test_tampered_token_is_rejected(): void
    {
        $token = app(JwtService::class)->issue($this->guest)['token'];
        [$h, $p, $s] = explode('.', $token);

        // El atacante intenta cambiar su rol a admin editando el payload.
        $payload = json_decode(base64_decode(strtr($p, '-_', '+/')), true);
        $payload['role'] = 'admin';
        $forged = $h.'.'.rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=').'.'.$s;

        $this->getJson('/api/reservas', ['Authorization' => "Bearer {$forged}"])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Firma inválida.');
    }

    public function test_expired_token_is_rejected(): void
    {
        $headers = $this->authHeaders($this->guest);

        $this->travel(2)->hours();

        $this->getJson('/api/reservas', $headers)
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Token expirado.');
    }

    public function test_logout_revokes_the_token(): void
    {
        $headers = $this->authHeaders($this->guest);

        $this->postJson('/api/auth/logout', [], $headers)->assertOk();

        $this->getJson('/api/auth/me', $headers)
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Token revocado.');
    }

    public function test_me_returns_the_authenticated_user(): void
    {
        $this->getJson('/api/auth/me', $this->authHeaders($this->reception))
            ->assertOk()
            ->assertJsonPath('user.email', 'rita@andes.test')
            ->assertJsonPath('user.role', 'recepcionista');
    }
}
