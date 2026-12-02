<?php

/**
 * Petsitters suspensos ou banidos não aparecem nas listagens nem podem ser reservados ou adicionados aos favoritos.
 * Suspended or banned petsitters are hidden from listings and cannot be booked or favourited.
 */

use App\Models\Animal;
use App\Models\Favourite;
use App\Models\Petsitter;
use App\Models\PetsitterService;
use App\Models\User;

/**
 * Dono com um animal pequeno e um petsitter aprovado (todos os dias) com um serviço.
 *
 * @return array{0: User, 1: Petsitter, 2: PetsitterService, 3: Animal}
 */
function hiddenPetsitterScenario(string $accountStatus): array
{
    $owner = User::factory()->create();
    $animal = Animal::factory()->create(['user_id' => $owner->id, 'size' => 'small']);
    $petsitter = Petsitter::factory()->approved()->create([
        'availability_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
    ]);
    $petsitter->user->update(['account_status' => $accountStatus]);
    $service = PetsitterService::create(['petsitter_id' => $petsitter->user_id, 'type' => 'pet-sitting', 'price' => 20]);

    return [$owner, $petsitter->fresh(), $service, $animal];
}

function listedPetsitterIds($response): array
{
    return collect($response->json('data'))->pluck('user_id')->map(fn ($id) => (int) $id)->all();
}

test('suspended and banned petsitters are hidden from the searches', function (string $status) {
    [$owner, $hidden] = hiddenPetsitterScenario($status);
    $visible = Petsitter::factory()->approved()->create();
    $admin = User::factory()->admin()->create();

    foreach ([
        $this->actingAs($owner)->getJson('/api/petsitters'),
        $this->actingAs($admin)->getJson('/api/petsitters'),
        $this->getJson('/api/petsitters/public'),
    ] as $response) {
        $ids = listedPetsitterIds($response->assertOk());
        expect($ids)->toContain($visible->user_id)->not->toContain($hidden->user_id);
    }

    // a página de verificações do admin continua a ver todos os aprovados
    $ids = listedPetsitterIds($this->actingAs($admin)->getJson('/api/petsitters?approval_status=approved')->assertOk());
    expect($ids)->toContain($hidden->user_id);
})->with(['suspended', 'banned']);

test('a suspended or banned petsitter cannot be booked', function (string $status) {
    [$owner, $petsitter, $service, $animal] = hiddenPetsitterScenario($status);
    $day = now()->addWeek()->toDateString();

    $this->actingAs($owner)
        ->postJson('/api/bookings', [
            'petsitter_id' => $petsitter->user_id,
            'service_id' => $service->id,
            'start_date' => $day,
            'end_date' => $day,
            'animal_ids' => [$animal->id],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['petsitter_id' => 'Este petsitter não está disponível para reservas.']);

    $this->getJson("/api/bookings/availability?petsitter_id={$petsitter->user_id}&start_date={$day}&end_date={$day}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('petsitter_id');

    $this->assertDatabaseCount('bookings', 0);
    $this->assertDatabaseMissing('notifications', ['user_id' => $petsitter->user_id]);
})->with(['suspended', 'banned']);

test('an active petsitter can still be booked', function () {
    [$owner, $petsitter, $service, $animal] = hiddenPetsitterScenario('active');
    $day = now()->addWeek()->toDateString();

    $this->actingAs($owner)
        ->postJson('/api/bookings', [
            'petsitter_id' => $petsitter->user_id,
            'service_id' => $service->id,
            'start_date' => $day,
            'end_date' => $day,
            'animal_ids' => [$animal->id],
        ])
        ->assertCreated();
});

test('a suspended or banned petsitter cannot be favourited and old favourites are hidden', function (string $status) {
    [$owner, $petsitter] = hiddenPetsitterScenario($status);
    $visible = Petsitter::factory()->approved()->create();
    Favourite::create(['user_id' => $owner->id, 'petsitter_id' => $visible->user_id]);
    $other = Petsitter::factory()->approved()->create();
    Favourite::create(['user_id' => $owner->id, 'petsitter_id' => $other->user_id]);
    $other->user->update(['account_status' => $status]);

    $this->actingAs($owner)
        ->postJson('/api/favourites', ['petsitter_id' => $petsitter->user_id])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Este petsitter não pode ser adicionado aos favoritos.');

    $ids = listedPetsitterIds($this->getJson('/api/favourites')->assertOk());
    expect($ids)->toBe([$visible->user_id]);

    // o favorito antigo fica guardado e volta a aparecer quando a conta for reativada
    $this->assertDatabaseHas('favourites', ['user_id' => $owner->id, 'petsitter_id' => $other->user_id]);
})->with(['suspended', 'banned']);

test('posts of a suspended or banned petsitter are hidden', function (string $status) {
    [$owner, $petsitter] = hiddenPetsitterScenario($status);
    $visible = Petsitter::factory()->approved()->create();
    $hiddenPost = $petsitter->posts()->create(['title' => 'Escondido', 'description' => 'x', 'photos' => []]);
    $visiblePost = $visible->posts()->create(['title' => 'Visível', 'description' => 'x', 'photos' => []]);

    $ids = collect($this->actingAs($owner)->getJson('/api/posts')->assertOk()->json('data'))->pluck('id')->all();
    expect($ids)->toContain($visiblePost->id)->not->toContain($hiddenPost->id);

    $this->getJson("/api/petsitters/{$petsitter->user_id}/posts")->assertForbidden();
    $this->getJson("/api/petsitters/{$visible->user_id}/posts")->assertOk();

    // o admin continua a ver os posts
    $this->actingAs(User::factory()->admin()->create())
        ->getJson("/api/petsitters/{$petsitter->user_id}/posts")
        ->assertOk()
        ->assertJsonPath('data.0.id', $hiddenPost->id);
})->with(['suspended', 'banned']);
