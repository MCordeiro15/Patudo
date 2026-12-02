<?php

/**
 * Testes da conversa dos tickets de suporte e da página Suporte do administrador.
 * Tests for the support ticket conversation and the admin support page API.
 */

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use Illuminate\Support\Carbon;

function makeSupportTicket(array $attributes = []): SupportTicket
{
    return SupportTicket::create([
        'user_id' => $attributes['user_id'] ?? User::factory()->create()->id,
        'subject' => 'Não consigo entrar',
        'description' => 'Esqueci-me da palavra-passe.',
        'type' => 'help',
        'status' => 'open',
        ...$attributes,
    ]);
}

// ---------- Lista do admin ----------

test('admin lists help tickets by tab with counts', function () {
    $admin = User::factory()->admin()->create();
    makeSupportTicket(['status' => 'open']);
    makeSupportTicket(['status' => 'in_progress']);
    makeSupportTicket(['status' => 'archived']);
    makeSupportTicket(['status' => 'closed']);
    makeSupportTicket(['status' => 'open', 'type' => 'complaint']); // denúncias não entram

    $this->actingAs($admin)->getJson('/api/admin/support-tickets')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('counts', ['open' => 2, 'archived' => 1, 'closed' => 1]);

    $this->actingAs($admin)->getJson('/api/admin/support-tickets?tab=archived')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'archived');

    $this->actingAs($admin)->getJson('/api/admin/support-tickets?tab=closed')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'closed');

    $this->actingAs($admin)->getJson('/api/admin/support-tickets?tab=xpto')->assertUnprocessable();
});

test('admin searches help tickets by subject, user and id', function () {
    $admin = User::factory()->admin()->create();
    $joana = User::factory()->create(['name' => 'Joana Silva', 'email' => 'joana@example.com']);
    $byJoana = makeSupportTicket(['user_id' => $joana->id, 'subject' => 'Dúvida geral']);
    $payment = makeSupportTicket(['subject' => 'Pagamento não recebido']);

    $this->actingAs($admin)->getJson('/api/admin/support-tickets?search=Pagamento')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $payment->id);
    $this->actingAs($admin)->getJson('/api/admin/support-tickets?search=Joana')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $byJoana->id);
    $this->actingAs($admin)->getJson('/api/admin/support-tickets?search=%23'.$byJoana->id)
        ->assertJsonPath('data.0.id', $byJoana->id);
});

test('tickets created at the same moment are listed by number, newest first, without repeating across pages', function () {
    $admin = User::factory()->admin()->create();
    $this->freezeTime();
    $ids = collect(range(1, 10))->map(fn () => makeSupportTicket()->id);

    $firstPage = $this->actingAs($admin)->getJson('/api/admin/support-tickets?per_page=5')->json('data.*.id');
    $secondPage = $this->actingAs($admin)->getJson('/api/admin/support-tickets?per_page=5&page=2')->json('data.*.id');

    expect([...$firstPage, ...$secondPage])->toBe($ids->sortDesc()->values()->all());
});

test('admin support list requires an admin session', function () {
    $this->getJson('/api/admin/support-tickets')->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson('/api/admin/support-tickets')->assertForbidden();
});

test('admin support tickets provide avatar urls for uploaded and generic photos', function () {
    $admin = User::factory()->admin()->create();
    $photo = 'data:image/png;base64,YQ==';
    $withPhoto = User::factory()->create(['avatar' => $photo]);
    $withoutPhoto = User::factory()->create(['name' => 'Pessoa sem Foto', 'avatar' => null]);
    $photoTicket = makeSupportTicket(['user_id' => $withPhoto->id]);
    $genericTicket = makeSupportTicket(['user_id' => $withoutPhoto->id]);

    $response = $this->actingAs($admin)->getJson('/api/admin/support-tickets')->assertOk();
    $tickets = collect($response->json('data'))->keyBy('id');

    $photoUrl = route('users.avatar', [
        'user' => $withPhoto->id,
        'v' => substr(md5($photo), 0, 8),
    ]);
    $genericUrl = 'https://ui-avatars.com/api/?name=Pessoa+sem+Foto&background=random';

    expect($tickets[$photoTicket->id]['creator']['avatar_url'])->toBe($photo)
        ->and($tickets[$genericTicket->id]['creator']['avatar_url'])->toBe($genericUrl);

    $this->getJson("/api/admin/support-tickets/{$photoTicket->id}")
        ->assertOk()
        ->assertJsonPath('data.user.avatar_url', $photoUrl);
    $this->getJson("/api/admin/support-tickets/{$genericTicket->id}")
        ->assertOk()
        ->assertJsonPath('data.user.avatar_url', $genericUrl);
});

test('admin detail shows the user, the claimant and the conversation', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin Ana']);
    $owner = User::factory()->create(['account_status' => 'suspended']);
    $ticket = makeSupportTicket(['user_id' => $owner->id, 'claimed_by' => $admin->id, 'status' => 'in_progress']);
    SupportTicketMessage::create(['support_ticket_id' => $ticket->id, 'user_id' => $admin->id, 'body' => 'Olá!']);

    $this->actingAs($admin)->getJson("/api/admin/support-tickets/{$ticket->id}")
        ->assertOk()
        ->assertJsonPath('data.user.id', $owner->id)
        ->assertJsonPath('data.user.type', 'owner')
        ->assertJsonPath('data.user.account_status', 'suspended')
        ->assertJsonPath('data.claimant.name', 'Admin Ana')
        ->assertJsonCount(2, 'data.messages')
        ->assertJsonPath('data.messages.0.is_description', true)
        ->assertJsonPath('data.messages.1.body', 'Olá!');
});

test('admin can archive a help ticket and it stops accepting messages', function () {
    $admin = User::factory()->admin()->create();
    $ticket = makeSupportTicket();

    $this->actingAs($admin)->postJson("/api/admin/support-tickets/{$ticket->id}/archive")
        ->assertOk()
        ->assertJsonPath('data.status', 'archived');

    $this->actingAs($admin)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Olá'])
        ->assertUnprocessable();

    $complaint = makeSupportTicket(['type' => 'complaint']);
    $this->actingAs($admin)->postJson("/api/admin/support-tickets/{$complaint->id}/archive")->assertNotFound();
});

// ---------- Conversa ----------

test('conversation is chronological and starts with the ticket description', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $ticket = makeSupportTicket(['user_id' => $owner->id]);

    Carbon::setTestNow(now()->addMinutes(5));
    SupportTicketMessage::create(['support_ticket_id' => $ticket->id, 'user_id' => $admin->id, 'body' => 'Primeira resposta']);
    Carbon::setTestNow(now()->addMinutes(5));
    SupportTicketMessage::create(['support_ticket_id' => $ticket->id, 'user_id' => $owner->id, 'body' => 'Obrigado']);
    Carbon::setTestNow();

    $this->actingAs($owner)->getJson("/api/support-tickets/{$ticket->id}/messages")
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.body', 'Esqueci-me da palavra-passe.')
        ->assertJsonPath('data.0.is_admin', false)
        ->assertJsonPath('data.1.body', 'Primeira resposta')
        ->assertJsonPath('data.1.is_admin', true)
        ->assertJsonPath('data.1.author.id', $admin->id)
        ->assertJsonPath('data.2.body', 'Obrigado');
});

test('owner can reply with a valid body', function () {
    $owner = User::factory()->create();
    $ticket = makeSupportTicket(['user_id' => $owner->id]);

    $this->actingAs($owner)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Mais detalhes'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'Mais detalhes')
        ->assertJsonPath('data.is_admin', false);

    // o utilizador a responder não muda o estado
    expect($ticket->fresh()->status)->toBe('open');

    $this->actingAs($owner)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => ''])
        ->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->actingAs($owner)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => str_repeat('a', 2001)])
        ->assertUnprocessable()->assertJsonValidationErrors('body');
    $this->actingAs($owner)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => str_repeat('a', 2000)])
        ->assertCreated();
});

test('first admin reply moves the ticket to in progress without claiming it', function () {
    $first = User::factory()->admin()->create();
    $second = User::factory()->admin()->create();
    $ticket = makeSupportTicket();

    $this->actingAs($first)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Vamos ver'])
        ->assertCreated();

    $ticket->refresh();
    expect($ticket->status)->toBe('in_progress')
        ->and($ticket->claimed_by)->toBeNull();

    // outro admin responde depois e assume
    $this->actingAs($second)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Eu trato disto'])
        ->assertCreated();
    $this->actingAs($second)->postJson("/api/support-tickets/{$ticket->id}/claim")->assertOk();

    expect($ticket->fresh()->claimed_by)->toBe($second->id);

    // depois do claim, o outro admin continua a ver e a responder
    $this->actingAs($first)->getJson("/api/support-tickets/{$ticket->id}/messages")->assertOk()->assertJsonCount(3, 'data');
    $this->actingAs($first)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Também estou a ver'])
        ->assertCreated();
    expect($ticket->fresh()->claimed_by)->toBe($second->id);
});

test('only the owner and admins see and reply to a ticket', function () {
    $ticket = makeSupportTicket();
    $other = User::factory()->create();

    $this->getJson("/api/support-tickets/{$ticket->id}/messages")->assertUnauthorized();
    $this->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Olá'])->assertUnauthorized();

    $this->actingAs($other)->getJson("/api/support-tickets/{$ticket->id}/messages")->assertForbidden();
    $this->actingAs($other)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Olá'])->assertForbidden();
});

test('suspended user can open a help ticket and talk in it, but banned user cannot', function () {
    $suspended = User::factory()->create(['account_status' => 'suspended', 'suspended_until' => now()->addWeek()]);

    $ticketId = $this->actingAs($suspended)->postJson('/api/support-tickets', [
        'subject' => 'Conta suspensa',
        'description' => 'Podem rever?',
        'type' => 'help',
    ])->assertCreated()->json('data.id');

    $this->actingAs($suspended)->postJson("/api/support-tickets/{$ticketId}/messages", ['body' => 'Alguma novidade?'])
        ->assertCreated();
    $this->actingAs($suspended)->getJson("/api/support-tickets/{$ticketId}/messages")
        ->assertOk()->assertJsonCount(2, 'data');

    $banned = User::factory()->create(['account_status' => 'banned']);
    $bannedTicket = makeSupportTicket(['user_id' => $banned->id]);
    $this->actingAs($banned)->postJson("/api/support-tickets/{$bannedTicket->id}/messages", ['body' => 'Olá'])
        ->assertForbidden();
});

test('admin reply notifies the ticket owner', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $ticket = makeSupportTicket(['user_id' => $owner->id]);

    $this->actingAs($admin)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Já está resolvido'])
        ->assertCreated();

    $this->assertDatabaseHas('notifications', ['user_id' => $owner->id, 'type' => 'support_reply']);

    // a resposta do próprio utilizador não gera notificação
    $this->actingAs($owner)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Obrigado'])
        ->assertCreated();
    expect($owner->notifications()->where('type', 'support_reply')->count())->toBe(1);
});

test('closed and archived tickets do not accept messages', function (string $status) {
    $owner = User::factory()->create();
    $admin = User::factory()->admin()->create();
    $ticket = makeSupportTicket(['user_id' => $owner->id, 'status' => $status]);

    $this->actingAs($owner)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Olá'])
        ->assertUnprocessable();
    $this->actingAs($admin)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Olá'])
        ->assertUnprocessable();

    expect(SupportTicketMessage::count())->toBe(0);
})->with(['closed', 'archived']);

// ---------- Página da conversa do utilizador ----------

test('conversation response includes the ticket header with status and claimant', function () {
    $admin = User::factory()->admin()->create(['name' => 'Admin Ana']);
    $owner = User::factory()->create();
    $ticket = makeSupportTicket(['user_id' => $owner->id, 'claimed_by' => $admin->id, 'status' => 'in_progress']);

    $this->actingAs($owner)->getJson("/api/support-tickets/{$ticket->id}/messages")
        ->assertOk()
        ->assertJsonPath('ticket.id', $ticket->id)
        ->assertJsonPath('ticket.subject', 'Não consigo entrar')
        ->assertJsonPath('ticket.status', 'in_progress')
        ->assertJsonPath('ticket.claimant.name', 'Admin Ana');
});

test('the admin reply notification links to the ticket conversation', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->create();
    $ticket = makeSupportTicket(['user_id' => $owner->id]);

    $this->actingAs($admin)->postJson("/api/support-tickets/{$ticket->id}/messages", ['body' => 'Olá'])->assertCreated();

    $this->assertDatabaseHas('notifications', [
        'user_id' => $owner->id,
        'type' => 'support_reply',
        'support_ticket_id' => $ticket->id,
    ]);

    $this->actingAs($owner)->getJson('/api/notifications')
        ->assertOk()
        ->assertJsonFragment([
            'support_ticket_id' => $ticket->id,
            'support_ticket_url' => "/support/tickets/{$ticket->id}",
        ]);
});

test('the ticket conversation page opens for the owner, also when suspended', function () {
    $owner = User::factory()->create();
    $ticket = makeSupportTicket(['user_id' => $owner->id]);

    $this->actingAs($owner)->get("/support/tickets/{$ticket->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SupportTicket')
            ->where('ticketId', $ticket->id)
            ->where('isSuspended', false));

    $owner->update(['account_status' => 'suspended', 'suspended_until' => now()->addWeek()]);

    $this->actingAs($owner->fresh())->get("/support/tickets/{$ticket->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('SupportTicket')
            ->where('isSuspended', true)
            ->whereNot('suspendedUntil', null));
});

test('support page lists only the signed-in user help tickets for replying', function () {
    $owner = User::factory()->create([
        'account_status' => 'suspended',
        'suspended_until' => now()->addWeek(),
    ]);
    $helpTicket = makeSupportTicket([
        'user_id' => $owner->id,
        'subject' => 'Rever suspensão',
        'status' => 'in_progress',
    ]);
    makeSupportTicket(['user_id' => $owner->id, 'type' => 'complaint']);
    makeSupportTicket();

    $this->actingAs($owner)->get('/support')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Support')
            ->has('supportTickets', 1)
            ->where('supportTickets.0.id', $helpTicket->id)
            ->where('supportTickets.0.subject', 'Rever suspensão')
            ->where('supportTickets.0.status', 'in_progress'));
});

test('the ticket conversation page requires a session', function () {
    $ticket = makeSupportTicket();

    $this->get("/support/tickets/{$ticket->id}")->assertRedirect('/login');
});
