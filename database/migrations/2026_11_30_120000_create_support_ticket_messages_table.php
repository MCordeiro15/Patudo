<?php

/**
 * Migração que cria as mensagens dos tickets de suporte (conversa entre o utilizador e a administração).
 * A descrição do ticket é a primeira mensagem e não é duplicada aqui.
 * Migration that creates the support ticket messages (conversation between the user and the admins).
 * The ticket description is the first message and is not duplicated here.
 */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_messages');
    }
};
