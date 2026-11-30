<?php

/**
 * Liga uma notificação a um ticket de suporte (ex.: "a administração respondeu"), para a notificação abrir a conversa.
 * Links a notification to a support ticket (e.g. "the admins replied"), so the notification opens the conversation.
 */
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->foreignId('support_ticket_id')->nullable()->after('booking_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('support_ticket_id');
        });
    }
};
