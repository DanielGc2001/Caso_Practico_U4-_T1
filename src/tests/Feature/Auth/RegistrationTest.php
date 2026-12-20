<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    /**
     * En el SaaS el registro crea la organización (tenant) y su usuario
     * administrador, y redirige al login del subdominio de la empresa.
     */
    public function test_new_organizations_can_register(): void
    {
        $response = $this->post('/register', [
            'organization' => 'Test Org',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirectContains('test-org.localhost');
        $this->assertStringEndsWith('/login', $response->headers->get('Location'));
        $this->assertDatabaseHas('tenants', ['slug' => 'test-org']);
        $this->assertDatabaseHas('users', ['email' => 'test@example.com', 'role' => 'admin']);
    }
}
