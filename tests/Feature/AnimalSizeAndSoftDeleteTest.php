<?php

/**
 * Porte dos animais só com small, medium ou large (guardado em minúsculas) e soft delete nos animais,
 * para as reservas antigas manterem os animais apagados.
 * Animal size limited to small/medium/large (stored lowercase) and soft-deleted animals kept in booking history.
 */

use App\Models\Animal;
use App\Models\Petsitter;
use App\Models\PetsitterService;
use App\Models\User;
use Database\Factories\BookingFactory;

function animalPayload(array $overrides = []): array
{
    return array_merge(['name' => 'Rex', 'species' => 'Cão', 'breed' => 'Rafeiro', 'size' => 'medium'], $overrides);
}

test('an invalid size is rejected when creating or updating an animal', function () {
    $owner = User::factory()->create();
    $animal = Animal::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($owner)
        ->postJson('/api/animals', animalPayload(['size' => 'Gigantesco']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['size' => 'O porte tem de ser pequeno, médio ou grande.']);

    $this->putJson("/api/animals/{$animal->id}", ['size' => 'enorme'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('size');

    expect($animal->fresh()->size)->toBe('small');
});

test('the size is stored in lowercase whatever the case sent', function () {
    $owner = User::factory()->create();

    $id = $this->actingAs($owner)
        ->postJson('/api/animals', animalPayload(['size' => ' Large ']))
        ->assertCreated()
        ->assertJsonPath('data.size', 'large')
        ->json('data.id');

    $this->putJson("/api/animals/{$id}", ['size' => 'Medium'])
        ->assertOk()
        ->assertJsonPath('data.size', 'medium');

    // o seeder exportado cria os animais com forceCreate: "Small" também fica em minúsculas
    expect(Animal::forceCreate(['user_id' => $owner->id, 'name' => 'Mia', 'species' => 'Gato', 'breed' => 'Persa', 'size' => 'Small'])->size)
        ->toBe('small');
});

test('a capitalised size that the petsitter accepts can be booked', function () {
    $owner = User::factory()->create();
    $animal = Animal::factory()->create(['user_id' => $owner->id, 'size' => 'Medium']);
    $petsitter = Petsitter::factory()->approved()->create([
        'accepted_sizes' => ['medium'],
        'availability_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
    ]);
    $service = PetsitterService::create(['petsitter_id' => $petsitter->user_id, 'type' => 'pet-sitting', 'price' => 20]);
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

test('deleting an animal keeps it in the bookings history but hides it everywhere else', function () {
    $owner = User::factory()->create();
    $animal = Animal::factory()->create(['user_id' => $owner->id, 'name' => 'Bobi']);
    $other = Animal::factory()->create(['user_id' => $owner->id]);
    $booking = BookingFactory::new()->create(['user_id' => $owner->id, 'status' => 'completed']);
    $booking->animals()->attach($animal->id);

    $this->actingAs($owner)->deleteJson("/api/animals/{$animal->id}")->assertNoContent();

    $this->assertSoftDeleted('animals', ['id' => $animal->id]);
    $this->assertDatabaseHas('animal_bookings', ['booking_id' => $booking->id, 'animal_id' => $animal->id]);

    // a reserva continua a mostrar o animal
    $this->getJson("/api/bookings/{$booking->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data.animals')
        ->assertJsonPath('data.animals.0.name', 'Bobi');

    // a lista de animais do dono já não o mostra e não se pode abrir nem apagar outra vez
    $ids = collect($this->getJson('/api/animals')->assertOk()->json('data'))->pluck('id')->all();
    expect($ids)->toBe([$other->id]);
    $this->getJson("/api/animals/{$animal->id}")->assertNotFound();
    $this->deleteJson("/api/animals/{$animal->id}")->assertNotFound();
});

test('a deleted animal cannot be used in a new booking', function () {
    $owner = User::factory()->create();
    $animal = Animal::factory()->create(['user_id' => $owner->id]);
    $petsitter = Petsitter::factory()->approved()->create([
        'availability_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
    ]);
    $service = PetsitterService::create(['petsitter_id' => $petsitter->user_id, 'type' => 'pet-sitting', 'price' => 20]);
    $animal->delete();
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
        ->assertJsonValidationErrors('animal_ids.0');
});
