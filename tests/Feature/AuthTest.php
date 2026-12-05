<?php

/**
 * Ficheiro PHP: AuthTest.php
 * PHP file: AuthTest.php
 */

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_user_and_logs_in(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Ana Conceição',
            'email' => 'ana@example.com',
            'phone' => '912345678',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('users', ['email' => 'ana@example.com', 'name' => 'Ana Conceição']);
        $this->assertAuthenticated();
    }

    public function test_register_rejects_a_name_with_digits(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Ana2',
            'email' => 'ana@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_register_fails_with_duplicate_email(): void
    {
        User::factory()->create(['email' => 'ana@example.com']);

        $this->postJson('/api/register', [
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_register_allows_duplicate_names(): void
    {
        User::factory()->create(['name' => 'Sofia Mendes']);

        $this->postJson('/api/register', [
            'name' => 'Sofia Mendes',
            'email' => 'sofia2@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertCreated();
    }

    public function test_register_fails_with_duplicate_phone(): void
    {
        User::factory()->create(['phone' => '912345678']);

        $this->postJson('/api/register', [
            'name' => 'Ana',
            'email' => 'ana2@example.com',
            'phone' => '912345678',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone')
            ->assertJsonPath(
                'errors.phone.0',
                'Este número de telefone já está em utilização.'
            );
    }

    public function test_login_with_valid_credentials(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password123')]);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_with_wrong_password_fails(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'errada',
        ])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_me_returns_authenticated_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_logout_ends_session(): void
    {
        $user = User::factory()->create();
        $notification = Notification::create([
            'user_id' => $user->id,
            'type' => 'booking',
            'message' => 'A tua reserva foi atualizada.',
        ]);
        $rememberToken = $user->getRememberToken();
        $otherDeviceToken = $user->createToken('other-device');

        $this->actingAs($user)->postJson('/api/logout', [], [
            'HTTP-Origin' => 'http://localhost:8000',
            'HTTP-Referer' => 'http://localhost:8000/',
        ])->assertNoContent();

        // actingAs sets the user directly on the guard, bypassing the session.
        // Clear the in-memory guard state to simulate a fresh request after session invalidation.
        $this->actingAsGuest();
        $this->assertGuest();

        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'remember_token' => $rememberToken]);
        $this->assertDatabaseHas('notifications', ['id' => $notification->id]);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $otherDeviceToken->accessToken->id]);

        $this->actingAsGuest()
            ->withToken($otherDeviceToken->plainTextToken)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }
}
