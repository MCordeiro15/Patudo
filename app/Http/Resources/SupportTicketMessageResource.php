<?php

/**
 * Recurso API de uma mensagem de um ticket de suporte: texto, autor, se o autor é admin e hora.
 * API resource for a support ticket message: text, author, whether the author is an admin and time.
 */

namespace App\Http\Resources;

use App\Models\SupportTicketMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SupportTicketMessage
 */
class SupportTicketMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'support_ticket_id' => $this->support_ticket_id,
            'body' => $this->body,
            'is_admin' => (bool) $this->author?->isAdmin(),
            'is_description' => false,
            'author' => $this->author ? ['id' => $this->author->id, 'name' => $this->author->name] : null,
            'created_at' => $this->created_at,
        ];
    }
}
