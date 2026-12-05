<?php

/**
 * Ficheiro PHP: UserTest.php
 * PHP file: UserTest.php
 */
use App\Models\User;

test('unauthenticated user cannot access user endpoints', function () {
    $this->getJson('/api/users')->assertUnauthorized();
});

test('regular user cannot list all users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/users')->assertForbidden();
});

test('admin can list all users', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->count(2)->create();

    $response = $this->actingAs($admin)->getJson('/api/users');

    $response->assertOk()
        ->assertJsonCount(3, 'data');
});

test('admin cannot create a user with digits in the name', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->postJson('/api/users', [
        'name' => 'Ana2',
        'email' => 'ana@example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertUnprocessable()->assertJsonValidationErrors('name');
});

test('user can view their own profile', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->getJson("/api/users/{$user->id}");

    $response->assertOk()
        ->assertJsonPath('data.id', $user->id);
});

test('user with a petsitter flag but no approved profile is not reported as an active petsitter', function () {
    $user = User::factory()->petsitter()->create();

    $this->actingAs($user)
        ->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('data.is_petsitter', false);
});

test('user cannot view another users profile', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $this->actingAs($user)->getJson("/api/users/{$otherUser->id}")->assertForbidden();
});

test('user can update their own profile', function () {
    $user = User::factory()->create(['name' => 'Old Name']);

    $response = $this->actingAs($user)->putJson("/api/users/{$user->id}", [
        'name' => 'Érica da Conceição',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.name', 'Érica da Conceição');

    $this->assertDatabaseHas('users', [
        'id' => $user->id,
        'name' => 'Érica da Conceição',
    ]);
});

test('user cannot update their profile with digits in the name', function () {
    $user = User::factory()->create(['name' => 'Ana Silva']);

    $this->actingAs($user)->putJson("/api/users/{$user->id}", [
        'name' => 'Ana2 Silva',
    ])->assertUnprocessable()->assertJsonValidationErrors('name');

    expect($user->fresh()->name)->toBe('Ana Silva');
});

test('user cannot update another users profile', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $this->actingAs($user)->putJson("/api/users/{$otherUser->id}", [
        'name' => 'Hacked Name',
    ])->assertForbidden();
});

test('regular user cannot suspend another user', function () {
    $user = User::factory()->create();
    $targetUser = User::factory()->create();

    $this->actingAs($user)->postJson("/api/users/{$targetUser->id}/suspend")->assertForbidden();
});

test('admin can suspend a user', function () {
    $admin = User::factory()->admin()->create();
    $targetUser = User::factory()->create();

    $response = $this->actingAs($admin)->postJson("/api/users/{$targetUser->id}/suspend", [
        'duration_days' => 7,
        'reason' => 'Violação das regras',
        'message' => 'A sua conta foi temporariamente suspensa.',
    ]);

    $response->assertOk();
    $this->assertDatabaseHas('users', [
        'id' => $targetUser->id,
        'account_status' => 'suspended',
    ]);
});

test('user can update their profile with an existing name', function () {
    $user = User::factory()->create(['name' => 'Ana Silva']);
    User::factory()->create(['name' => 'Sofia Mendes']);

    $this->actingAs($user)->putJson("/api/users/{$user->id}", [
        'name' => 'Sofia Mendes',
    ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Sofia Mendes');
});

test('user cannot update their profile with another users phone', function () {
    $user = User::factory()->create(['phone' => '912345678']);
    $otherUser = User::factory()->create(['phone' => '923456789']);

    $this->actingAs($user)->putJson("/api/users/{$user->id}", [
        'phone' => '923456789',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('phone')
        ->assertJsonPath(
            'errors.phone.0',
            'Este número de telefone já está em utilização.'
        );
});

test('a repeated phone written with spaces returns 422 instead of 500, and the own phone is saved cleaned', function () {
    $user = User::factory()->create(['phone' => '912345678']);
    User::factory()->create(['phone' => '923456789']);

    $this->actingAs($user)->patchJson("/api/users/{$user->id}", [
        'phone' => '923 456 789',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.phone.0', 'Este número de telefone já está em utilização.');

    $this->patchJson("/api/users/{$user->id}", ['phone' => '912 345 678'])->assertOk();
    expect($user->fresh()->phone)->toBe('912345678');

    // sem dígitos fica sem telefone (null), em vez de guardar texto vazio
    $this->patchJson("/api/users/{$user->id}", ['phone' => '---'])->assertOk();
    expect($user->fresh()->phone)->toBeNull();
});
