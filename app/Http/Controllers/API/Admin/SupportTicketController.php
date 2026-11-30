<?php

/**
 * Controlador API da página Suporte do administrador: lista dos pedidos de ajuda com separadores
 * (Abertos, Arquivados, Fechados), contadores e pesquisa, detalhe com a conversa e arquivar.
 * As denúncias (type "complaint") ficam na página Denúncias (ReportsController).
 * Admin support page API controller: help requests list with tabs, counts and search, detail and archive.
 */

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\SupportTicketMessageController;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminUserResource;
use App\Http\Resources\SupportTicketsResource;
use App\Models\SupportTicket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SupportTicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['open', 'archived', 'closed'])],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $baseQuery = SupportTicket::query()->where('type', 'help');
        $counts = [
            'open' => (clone $baseQuery)->whereIn('status', ['open', 'in_progress'])->count(),
            'archived' => (clone $baseQuery)->where('status', 'archived')->count(),
            'closed' => (clone $baseQuery)->where('status', 'closed')->count(),
        ];

        $query = (clone $baseQuery)
            ->with(['creator', 'claimant'])
            ->withCount('messages')
            ->withMax('messages', 'created_at');

        match ($filters['tab'] ?? 'open') {
            'open' => $query->whereIn('status', ['open', 'in_progress']),
            'archived' => $query->where('status', 'archived'),
            'closed' => $query->where('status', 'closed'),
        };

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(fn (Builder $query) => $query
                ->where('subject', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->when(ctype_digit(ltrim($search, '#')), fn (Builder $query) => $query->orWhere('id', (int) ltrim($search, '#')))
                ->orWhereHas('creator', fn (Builder $users) => $users
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")));
        }

        // mais recentes primeiro; o id desempata pedidos criados no mesmo segundo (ex.: os do seeder)
        $tickets = $query
            ->latest()
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();

        $data = $tickets->getCollection()->map(fn (SupportTicket $ticket) => [
            ...(new SupportTicketsResource($ticket))->resolve($request),
            'messages_count' => $ticket->messages_count + 1, // + a descrição (primeira mensagem)
            'last_message_at' => $ticket->messages_max_created_at ?? $ticket->created_at,
        ]);

        return response()->json([
            'data' => $data,
            'counts' => $counts,
            'meta' => [
                'current_page' => $tickets->currentPage(),
                'per_page' => $tickets->perPage(),
                'total' => $tickets->total(),
                'last_page' => $tickets->lastPage(),
            ],
        ]);
    }

    /**
     * Detalhe: o utilizador (tipo e estado da conta), o responsável (quem deu claim) e a conversa.
     */
    public function show(Request $request, SupportTicket $ticket): JsonResponse
    {
        $this->ensureHelp($ticket);
        $ticket->load(['creator', 'claimant', 'messages.author']);

        return response()->json(['data' => [
            'id' => $ticket->id,
            'subject' => $ticket->subject,
            'type' => $ticket->type,
            'status' => $ticket->status,
            'created_at' => $ticket->created_at,
            'updated_at' => $ticket->updated_at,
            'user' => $ticket->creator ? (new AdminUserResource($ticket->creator))->resolve($request) : null,
            'claimant' => $ticket->claimant ? ['id' => $ticket->claimant->id, 'name' => $ticket->claimant->name] : null,
            'messages' => SupportTicketMessageController::conversation($request, $ticket),
        ]]);
    }

    /**
     * Arquivar um pedido de ajuda (sai dos Abertos e deixa de aceitar mensagens).
     */
    public function archive(Request $request, SupportTicket $ticket): SupportTicketsResource
    {
        $this->ensureHelp($ticket);
        Gate::authorize('archive', $ticket);

        $ticket->update(['status' => 'archived']);

        return new SupportTicketsResource($ticket->load(['creator', 'claimant']));
    }

    private function ensureHelp(SupportTicket $ticket): void
    {
        abort_unless($ticket->type === 'help', 404);
    }
}
