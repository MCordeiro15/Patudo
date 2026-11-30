<?php

/**
 * Controlador API da conversa de um ticket de suporte (utilizador <-> administração).
 * Só o dono do ticket e os admins veem e respondem. Funciona para utilizadores suspensos nos pedidos de ajuda,
 * porque o suporte é o único sítio a que têm acesso.
 * API controller for a support ticket conversation (user <-> admins).
 */

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Resources\SupportTicketMessageResource;
use App\Models\Notification;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SupportTicketMessageController extends Controller
{
    /**
     * Conversa por ordem cronológica. A descrição do ticket aparece como primeira mensagem.
     */
    public function index(Request $request, SupportTicket $ticket): JsonResponse
    {
        Gate::authorize('view', $ticket);

        if ($blocked = $this->blockedAccountResponse($request->user(), $ticket)) {
            return $blocked;
        }

        $ticket->loadMissing('claimant');

        return response()->json([
            'data' => self::conversation($request, $ticket),
            // cabeçalho da página da conversa (assunto, estado e responsável)
            'ticket' => [
                'id' => $ticket->id,
                'subject' => $ticket->subject,
                'type' => $ticket->type,
                'status' => $ticket->status,
                'created_at' => $ticket->created_at,
                'claimant' => $ticket->claimant ? ['id' => $ticket->claimant->id, 'name' => $ticket->claimant->name] : null,
            ],
        ]);
    }

    /**
     * Nova mensagem. A primeira resposta de um admin a um ticket aberto passa-o a "in_progress",
     * sem dar claim (o claim só acontece na ação "Assumir").
     */
    public function store(Request $request, SupportTicket $ticket): JsonResponse
    {
        Gate::authorize('reply', $ticket);

        $user = $request->user();

        if ($blocked = $this->blockedAccountResponse($user, $ticket)) {
            return $blocked;
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        if (in_array($ticket->status, ['closed', 'archived'], true)) {
            return response()->json(['message' => 'Este ticket já não aceita mensagens.'], 422);
        }

        $message = DB::transaction(function () use ($ticket, $user, $data) {
            $message = $ticket->messages()->create([
                'user_id' => $user->id,
                'body' => $data['body'],
            ]);

            if ($user->isAdmin()) {
                if ($ticket->status === 'open') {
                    $ticket->update(['status' => 'in_progress']);
                }

                // o utilizador recebe uma notificação quando a administração responde
                if ($ticket->user_id !== $user->id) {
                    Notification::create([
                        'user_id' => $ticket->user_id,
                        'support_ticket_id' => $ticket->id,
                        'type' => 'support_reply',
                        'message' => "A administração respondeu ao seu pedido de suporte: {$ticket->subject}",
                    ]);
                }
            }

            return $message;
        });

        return (new SupportTicketMessageResource($message->load('author')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Conversa completa do ticket: a descrição (primeira mensagem) seguida das mensagens gravadas.
     *
     * @return list<array<string, mixed>>
     */
    public static function conversation(Request $request, SupportTicket $ticket): array
    {
        $ticket->loadMissing(['creator', 'messages.author']);

        $first = [
            'id' => null,
            'support_ticket_id' => $ticket->id,
            'body' => $ticket->description,
            'is_admin' => (bool) $ticket->creator?->isAdmin(),
            'is_description' => true,
            'author' => $ticket->creator ? ['id' => $ticket->creator->id, 'name' => $ticket->creator->name] : null,
            'created_at' => $ticket->created_at,
        ];

        return [
            $first,
            ...SupportTicketMessageResource::collection($ticket->messages)->resolve($request),
        ];
    }

    /**
     * Estas rotas não passam pelo EnsureAccountActive (o suporte é o único acesso de quem está suspenso),
     * por isso as regras de conta ficam aqui, iguais às da criação de tickets:
     * banido não tem acesso; suspenso só nos pedidos de ajuda.
     */
    private function blockedAccountResponse(User $user, SupportTicket $ticket): ?JsonResponse
    {
        if ($user->isAdmin()) {
            return null;
        }

        if ($user->account_status === 'banned') {
            return response()->json([
                'message' => 'A sua conta não tem acesso ao suporte.',
                'account_status' => 'banned',
            ], 403);
        }

        if ($user->account_status === 'suspended' && $ticket->type !== 'help') {
            return response()->json([
                'message' => 'Durante a suspensão apenas tem acesso aos pedidos de suporte geral.',
                'account_status' => 'suspended',
            ], 403);
        }

        return null;
    }
}
