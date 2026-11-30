<?php

/**
 * Testes da API de reservas do admin (/api/admin/bookings): lista com filtros e pesquisa, detalhe com histórico
 * de estados e cancelamento pelo admin.
 * Tests for the admin bookings API (/api/admin/bookings): list with filters and search, detail with status
 * history and cancellation by the admin.
 */
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\Notification;
use App\Models\Petsitter;
use App\Models\User;

/** Cria uma reserva entre um dono e um petsitter, no estado pedido. */
function makeAdminTestBooking(string $status = 'pending', array $owner = [], array $petsitter = []): Booking
{
    $sitter = Petsitter::factory()->approved()->create();
    if ($petsitter) {
        $sitter->user->update($petsitter);
    }

    return Booking::create([
        'user_id' => User::factory()->create($owner)->id,
        'petsitter_id' => $sitter->user_id,
        'start_date' => now()->addDays(3)->toDateString(),
        'end_date' => now()->addDays(5)->toDateString(),
        'status' => $status,
        'total_price' => 30,
    ]);
}

test('admin sees every booking, not only their own, in pages of eight', function () {
    $admin = User::factory()->admin()->create();
    foreach (range(1, 9) as $i) {
        makeAdminTestBooking();
    }

    $this->actingAs($admin)->getJson('/api/admin/bookings')
        ->assertOk()
        ->assertJsonPath('meta.total', 9)
        ->assertJsonPath('meta.per_page', 8)
        ->assertJsonCount(8, 'data');
});

test('bookings created at the same moment are listed by number, newest first, without repeating across pages', function () {
    $admin = User::factory()->admin()->create();
    $this->freezeTime();
    $ids = collect(range(1, 10))->map(fn () => makeAdminTestBooking()->id);

    $firstPage = $this->actingAs($admin)->getJson('/api/admin/bookings')->json('data.*.id');
    $secondPage = $this->actingAs($admin)->getJson('/api/admin/bookings?page=2')->json('data.*.id');

    expect([...$firstPage, ...$secondPage])->toBe($ids->sortDesc()->values()->all());
});

test('admin can filter bookings by status', function () {
    $admin = User::factory()->admin()->create();
    makeAdminTestBooking('pending');
    $completed = makeAdminTestBooking('completed');
    makeAdminTestBooking('cancelled');

    $this->actingAs($admin)->getJson('/api/admin/bookings?status=completed')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $completed->id);

    $this->getJson('/api/admin/bookings?status=nao-existe')->assertUnprocessable();
});

test('admin can search bookings by number, owner or petsitter name', function () {
    $admin = User::factory()->admin()->create();
    $byOwner = makeAdminTestBooking(owner: ['name' => 'Dona Procurada']);
    $bySitter = makeAdminTestBooking(petsitter: ['name' => 'Cuidador Procurado']);
    makeAdminTestBooking();

    $this->actingAs($admin)->getJson('/api/admin/bookings?search=Dona Procurada')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $byOwner->id);

    $this->getJson('/api/admin/bookings?search=Cuidador Procurado')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $bySitter->id);

    $this->getJson('/api/admin/bookings?search='.$bySitter->id)
        ->assertJsonPath('data.0.id', $bySitter->id);
});

test('only admins can use the admin bookings api', function () {
    $booking = makeAdminTestBooking();

    $this->getJson('/api/admin/bookings')->assertUnauthorized();

    $this->actingAs(User::factory()->create())->getJson('/api/admin/bookings')->assertForbidden();
    $this->getJson("/api/admin/bookings/{$booking->id}")->assertForbidden();
    $this->postJson("/api/admin/bookings/{$booking->id}/cancel")->assertForbidden();

    expect($booking->fresh()->status)->toBe('pending');
});

test('status changes are recorded in the history shown on the booking detail', function () {
    $admin = User::factory()->admin()->create();
    $booking = makeAdminTestBooking('pending');
    $petsitter = User::find($booking->petsitter_id);

    // o petsitter aceita a reserva pelo endpoint normal
    $this->actingAs($petsitter)
        ->patchJson("/api/bookings/{$booking->id}/status", ['status' => 'approved'])
        ->assertOk();

    $this->actingAs($admin)->getJson("/api/admin/bookings/{$booking->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonCount(1, 'data.status_history')
        ->assertJsonPath('data.status_history.0.old_status', 'pending')
        ->assertJsonPath('data.status_history.0.new_status', 'approved')
        ->assertJsonPath('data.status_history.0.changed_by', $petsitter->id);
});

test('admin can cancel a pending or approved booking and both sides are notified', function (string $status) {
    $admin = User::factory()->admin()->create();
    $booking = makeAdminTestBooking($status);

    $this->actingAs($admin)->postJson("/api/admin/bookings/{$booking->id}/cancel")
        ->assertOk();

    expect($booking->fresh()->status)->toBe('cancelled');

    $history = BookingStatusHistory::where('booking_id', $booking->id)->sole();
    expect($history->old_status)->toBe($status)
        ->and($history->new_status)->toBe('cancelled')
        ->and($history->changed_by)->toBe($admin->id);

    foreach ([$booking->user_id, $booking->petsitter_id] as $userId) {
        expect(Notification::where('user_id', $userId)->where('booking_id', $booking->id)->value('message'))
            ->toBe('A reserva foi cancelada pela administração.');
    }
})->with(['pending', 'approved']);

test('admin cannot cancel a booking that is already finished', function (string $status) {
    $admin = User::factory()->admin()->create();
    $booking = makeAdminTestBooking($status);

    $this->actingAs($admin)->postJson("/api/admin/bookings/{$booking->id}/cancel")
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Só é possível cancelar reservas pendentes ou aceites.');

    expect($booking->fresh()->status)->toBe($status)
        ->and(BookingStatusHistory::where('booking_id', $booking->id)->exists())->toBeFalse()
        ->and(Notification::where('booking_id', $booking->id)->exists())->toBeFalse();
})->with(['completed', 'rejected', 'cancelled']);
