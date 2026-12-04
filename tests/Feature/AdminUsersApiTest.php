<?php

use App\Models\Animal;
use App\Models\Booking;
use App\Models\Notification;
use App\Models\Petsitter;
use App\Models\Review;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

test('admin user list is paginated in groups of eight and supports search and filters', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->count(9)->create();

    $target = User::factory()->petsitter()->create([
        'name' => 'Pessoa Procurada',
        'email' => 'procurada@example.test',
        'account_status' => 'suspended',
    ]);

    $this->actingAs($admin)->getJson('/api/admin/users')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 8)
        ->assertJsonCount(8, 'data');

    $this->getJson('/api/admin/users?search=procurada&type=petsitter&status=suspended')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $target->id);
});

test('admin user list includes custom photos and a generated avatar when no photo exists', function () {
    $admin = User::factory()->admin()->create();
    $photo = 'data:image/png;base64,YQ==';
    $withPhoto = User::factory()->create([
        'name' => 'Pessoa com Foto',
        'avatar' => $photo,
    ]);
    $withoutPhoto = User::factory()->create([
        'name' => 'Pessoa sem Foto',
        'avatar' => null,
    ]);

    $users = collect($this->actingAs($admin)->getJson('/api/admin/users')->assertOk()->json('data'));

    expect($users->firstWhere('id', $withPhoto->id)['avatar_url'])
        ->toBe(route('users.avatar', [
            'user' => $withPhoto->id,
            'v' => substr(md5($photo), 0, 8),
        ]))
        ->and($users->firstWhere('id', $withoutPhoto->id)['avatar_url'])
        ->toBe('https://ui-avatars.com/api/?name=Pessoa+sem+Foto&background=random');
});

test('admin can export the filtered user list as csv', function () {
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create([
        'name' => 'CSV Pessoa',
        'email' => 'csv@example.test',
    ]);

    $response = $this->actingAs($admin)
        ->get('/api/admin/users/export?search=csv');

    $response->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    expect($response->streamedContent())
        ->toContain('id,name,email')
        ->toContain((string) $target->id)
        ->toContain('csv@example.test');
});

test('admin can see user account data, counts, and recent activity', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->petsitter()->create();
    Animal::factory()->create(['user_id' => $user->id]);
    $petsitter = Petsitter::factory()->create();
    Booking::create([
        'user_id' => $user->id,
        'petsitter_id' => $petsitter->user_id,
        'start_date' => now()->addDay()->toDateString(),
        'end_date' => now()->addDays(2)->toDateString(),
        'status' => 'pending',
        'total_price' => 100,
    ]);
    SupportTicket::create([
        'user_id' => $user->id,
        'subject' => 'Ajuda',
        'description' => 'Pedido de ajuda',
        'type' => 'help',
        'status' => 'open',
    ]);

    $this->actingAs($admin)->getJson("/api/admin/users/{$user->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $user->id)
        ->assertJsonPath('data.account_status', 'active')
        ->assertJsonPath('data.counts.animals', 1)
        ->assertJsonPath('data.counts.bookings', 1)
        ->assertJsonPath('data.counts.support_tickets', 1)
        ->assertJsonFragment(['type' => 'animal']);
});

test('admin user detail includes the last access timestamp', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create(['last_login_at' => now()->subDay()]);

    $response = $this->actingAs($admin)->getJson("/api/admin/users/{$user->id}")->assertOk();

    expect($response->json('data.last_login_at'))
        ->toBe($user->fresh()->last_login_at->toJSON());
});

test('admin user detail uses the petsitters service location when user location is empty', function () {
    $admin = User::factory()->admin()->create();
    $petsitterUser = User::factory()->petsitter()->create(['location' => null]);
    Petsitter::factory()->create([
        'user_id' => $petsitterUser->id,
        'service_location' => 'Ribeira Grande',
    ]);

    $this->actingAs($admin)->getJson("/api/admin/users/{$petsitterUser->id}")
        ->assertOk()
        ->assertJsonPath('data.location', 'Ribeira Grande');
});

test('admin can see animals associated with an owner', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $animal = Animal::factory()->create([
        'user_id' => $owner->id,
        'name' => 'Luna',
        'species' => 'Dog',
        'breed' => 'Labrador',
        'size' => 'Large',
        'sex' => 'Fêmea',
        'age' => 4,
        'weight' => 24.5,
        'photo' => 'animals/luna.jpg',
    ]);
    Animal::factory()->create();

    $this->actingAs($admin)->getJson("/api/admin/users/{$owner->id}")
        ->assertOk()
        ->assertJsonPath('data.type', 'owner')
        ->assertJsonCount(1, 'data.animals')
        ->assertJsonPath('data.animals.0.id', $animal->id)
        ->assertJsonPath('data.animals.0.name', 'Luna')
        ->assertJsonPath('data.animals.0.species', 'Dog')
        ->assertJsonPath('data.animals.0.breed', 'Labrador')
        ->assertJsonPath('data.animals.0.sex', 'Fêmea')
        ->assertJsonPath('data.animals.0.age', 4)
        ->assertJsonPath('data.animals.0.photo', 'animals/luna.jpg');

    $ownerWithoutAnimals = User::factory()->create();
    $this->getJson("/api/admin/users/{$ownerWithoutAnimals->id}")
        ->assertOk()
        ->assertJsonCount(0, 'data.animals')
        ->assertJsonPath('data.counts.animals', 0);
});

test('admin can see the posts published by a petsitter, newest first', function () {
    $admin = User::factory()->admin()->create();
    $petsitter = Petsitter::factory()->approved()->create();
    $older = $petsitter->posts()->create([
        'title' => 'Passeio no parque',
        'description' => 'Fomos ao parque com o Bobi.',
        'photos' => ['posts/parque.jpg', 'data:image/png;base64,AAAA'],
    ]);
    $older->forceFill(['created_at' => now()->subDays(3)])->save();
    $newer = $petsitter->posts()->create(['title' => null, 'description' => 'Sem fotos desta vez.']);
    Petsitter::factory()->approved()->create()->posts()->create(['description' => 'De outro cuidador.']);

    $this->actingAs($admin)->getJson("/api/admin/users/{$petsitter->user_id}")
        ->assertOk()
        ->assertJsonPath('data.type', 'petsitter')
        ->assertJsonCount(2, 'data.posts')
        ->assertJsonPath('data.counts.posts', 2)
        ->assertJsonPath('data.posts.0.id', $newer->id)
        ->assertJsonPath('data.posts.0.title', null)
        ->assertJsonPath('data.posts.0.photos', [])
        ->assertJsonPath('data.posts.1.id', $older->id)
        ->assertJsonPath('data.posts.1.title', 'Passeio no parque')
        ->assertJsonPath('data.posts.1.description', 'Fomos ao parque com o Bobi.')
        // caminhos do storage passam a URL; fotos em base64 ficam como estão
        ->assertJsonPath('data.posts.1.photos', [Storage::disk('public')->url('posts/parque.jpg'), 'data:image/png;base64,AAAA']);

    // um dono não tem publicações
    $this->getJson('/api/admin/users/'.User::factory()->create()->id)
        ->assertOk()
        ->assertJsonCount(0, 'data.posts');
});

test('only admins can see a petsitters posts in the admin user page', function () {
    $petsitter = Petsitter::factory()->approved()->create();
    $petsitter->posts()->create(['description' => 'Publicação']);

    $this->actingAs(User::factory()->create())
        ->getJson("/api/admin/users/{$petsitter->user_id}")
        ->assertForbidden();
});

test('admin can see a petsitters rating and reviews', function () {
    $admin = User::factory()->admin()->create();
    $petsitterUser = User::factory()->petsitter()->create();
    Petsitter::factory()->create(['user_id' => $petsitterUser->id]);

    $createReview = function (string $authorName, int $rating, string $status, ?string $comment) use ($petsitterUser) {
        $author = User::factory()->create(['name' => $authorName]);
        $booking = Booking::create([
            'user_id' => $author->id,
            'petsitter_id' => $petsitterUser->id,
            'start_date' => now()->subDays(5)->toDateString(),
            'end_date' => now()->subDays(3)->toDateString(),
            'status' => 'completed',
            'total_price' => 30,
        ]);

        return Review::forceCreate([
            'booking_id' => $booking->id,
            'petsitter_id' => $petsitterUser->id,
            'star_rating' => $rating,
            'status' => $status,
            'comment' => $comment,
        ]);
    };

    $published = $createReview('Carla Dias', 5, Review::PUBLISHED, 'Excelente cuidador!');
    $flagged = $createReview('Rui Costa', 4, Review::FLAGGED, null);
    $removed = $createReview('Ana Silva', 1, Review::REMOVED, 'Avaliação removida');

    $this->actingAs($admin)->getJson("/api/admin/users/{$petsitterUser->id}")
        ->assertOk()
        ->assertJsonPath('data.average_rating', 4.5)
        ->assertJsonPath('data.reviews_count', 2)
        ->assertJsonCount(3, 'data.reviews')
        ->assertJsonFragment([
            'id' => $published->id,
            'star_rating' => 5,
            'comment' => 'Excelente cuidador!',
            'status' => Review::PUBLISHED,
            'author' => 'Carla Dias',
        ])
        ->assertJsonFragment([
            'id' => $flagged->id,
            'star_rating' => 4,
            'comment' => null,
            'status' => Review::FLAGGED,
            'author' => 'Rui Costa',
        ])
        ->assertJsonFragment([
            'id' => $removed->id,
            'status' => Review::REMOVED,
            'author' => 'Ana Silva',
        ]);
});

test('admin can see a petsitters services and prices', function () {
    $admin = User::factory()->admin()->create();
    $petsitterUser = User::factory()->petsitter()->create();
    $petsitter = Petsitter::factory()->approved()->create(['user_id' => $petsitterUser->id]);
    $walkService = $petsitter->services()->create(['type' => 'Passeio', 'price' => 12.5]);
    $sittingService = $petsitter->services()->create(['type' => 'Pet sitting', 'price' => 25]);

    $this->actingAs($admin)->getJson("/api/admin/users/{$petsitterUser->id}")
        ->assertOk()
        ->assertJsonCount(2, 'data.services')
        ->assertJsonPath('data.services.0.id', $walkService->id)
        ->assertJsonPath('data.services.0.type', 'Passeio')
        ->assertJsonPath('data.services.0.price', 12.5)
        ->assertJsonPath('data.services.1.id', $sittingService->id)
        ->assertJsonPath('data.services.1.type', 'Pet sitting')
        ->assertJsonPath('data.services.1.price', 25);
});

test('admin can suspend a user and send a notification warning', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->postJson("/api/admin/users/{$user->id}/suspend", [
            'duration_days' => 7,
            'reason' => 'Violação das regras',
            'message' => 'A sua conta foi temporariamente suspensa.',
        ])
        ->assertOk()
        ->assertJsonPath('data.account_status', 'suspended');

    $this->postJson("/api/admin/users/{$user->id}/warning", [
        'message' => 'Por favor, reveja as regras da comunidade.',
    ])->assertCreated()
        ->assertJsonPath('data.type', 'admin_warning')
        ->assertJsonPath('data.message', 'Por favor, reveja as regras da comunidade.');

    expect(Notification::where('user_id', $user->id)->count())->toBe(2);

    $this->getJson("/api/admin/users/{$user->id}")
        ->assertOk()
        ->assertJsonFragment([
            'type' => 'notification',
            'description' => 'Aviso enviado pela administração',
        ]);
});

test('admin moderation rejects administrator and self targets for every action', function () {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();
    $targets = [$otherAdmin, $admin];
    $actions = [
        'ban' => [
            'reason' => 'Violação das regras',
            'message' => 'A sua conta foi banida.',
        ],
        'suspend' => [
            'duration_days' => 7,
            'reason' => 'Violação das regras',
            'message' => 'A sua conta foi suspensa.',
        ],
        'warning' => [
            'message' => 'Reveja as regras da comunidade.',
        ],
    ];

    $this->actingAs($admin);

    foreach ($targets as $target) {
        foreach ($actions as $action => $payload) {
            $this->postJson("/api/admin/users/{$target->id}/{$action}", $payload)
                ->assertUnprocessable();
        }
    }

    expect($admin->fresh()->account_status)->toBe('active')
        ->and($otherAdmin->fresh()->account_status)->toBe('active');
    $this->assertDatabaseCount('notifications', 0);
});

test('legacy user suspend route no longer exists', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->postJson("/api/users/{$user->id}/suspend", [
            'duration_days' => 7,
            'reason' => 'Violação das regras',
            'message' => 'A sua conta foi suspensa.',
        ])
        ->assertNotFound();
});

test('admin can create and read internal notes while non admins are forbidden', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)
        ->postJson("/api/admin/users/{$user->id}/notes", ['note' => 'Nota interna'])
        ->assertCreated()
        ->assertJsonPath('data.note', 'Nota interna');

    $this->getJson("/api/admin/users/{$user->id}/notes")
        ->assertOk()
        ->assertJsonPath('data.0.note', 'Nota interna');

    $this->actingAs(User::factory()->create())
        ->getJson("/api/admin/users/{$user->id}/notes")
        ->assertForbidden();
});

test('guests and non admins cannot access admin user endpoints', function () {
    $user = User::factory()->create();

    $this->getJson('/api/admin/users')->assertUnauthorized();

    $this->actingAs(User::factory()->create())
        ->getJson("/api/admin/users/{$user->id}")
        ->assertForbidden();
});
