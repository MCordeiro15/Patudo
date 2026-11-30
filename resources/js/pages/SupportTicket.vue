<!-- Conversa de um pedido de suporte, do lado do utilizador: ver as respostas da equipa e responder. -->
<!-- Support request conversation, user side: see the team's replies and reply. -->
<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Lock, LogOut, PawPrint, Send, ShieldAlert } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import logoPatudo from '@/../../assets/logoPatudo.svg';
import { logout } from '@/composables/useAuth';

type Status = 'open' | 'in_progress' | 'archived' | 'closed';

interface ApiMessage {
    id: number | null;
    body: string;
    is_admin: boolean;
    is_description: boolean;
    author: { id: number; name: string } | null;
    created_at: string;
}

interface ApiTicket {
    id: number;
    subject: string;
    status: Status;
    created_at: string;
    claimant: { id: number; name: string } | null;
}

const props = defineProps<{
    ticketId: number;
    isSuspended: boolean;
    suspendedUntil: string | null;
}>();

const MAX_LENGTH = 2000;

const ticket = ref<ApiTicket | null>(null);
const messages = ref<ApiMessage[]>([]);
const loadError = ref('');
const body = ref('');
const sendError = ref('');
const isSending = ref(false);
const messagesBox = ref<HTMLElement | null>(null);
let refreshTimer: ReturnType<typeof setInterval> | undefined;

const statusInfo: Record<Status, { label: string; className: string }> = {
    open: { label: 'Aberto', className: 'is-open' },
    in_progress: { label: 'Em curso', className: 'is-progress' },
    archived: { label: 'Arquivado', className: 'is-archived' },
    closed: { label: 'Fechado', className: 'is-closed' },
};

// fechado ou arquivado já não aceita mensagens
const isLocked = computed(() => ticket.value?.status === 'closed' || ticket.value?.status === 'archived');

const ticketNumber = computed(() => String(props.ticketId).padStart(4, '0'));

const ownerLine = computed(() => {
    if (!ticket.value) return '';
    if (ticket.value.status === 'archived') return 'Pedido arquivado pela equipa';
    if (ticket.value.claimant) return `Responsável: ${ticket.value.claimant.name} (equipa Patudo)`;
    return messages.value.some((m) => m.is_admin) ? 'A equipa ainda não assumiu o pedido' : 'A equipa ainda não respondeu';
});

const formattedSuspensionEnd = computed(() => {
    if (!props.suspendedUntil) return null;
    const date = new Date(props.suspendedUntil);
    return Number.isNaN(date.getTime()) ? null : new Intl.DateTimeFormat('pt-PT', { dateStyle: 'long' }).format(date);
});

function getXsrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

function apiFetch(url: string, options: RequestInit = {}) {
    return fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': getXsrfToken(),
            ...options.headers,
        },
    });
}

// "há 2 horas", "há 3 dias"
function ago(iso: string): string {
    const minutes = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 60000));
    if (minutes < 1) return 'agora mesmo';
    if (minutes < 60) return `há ${minutes} ${minutes === 1 ? 'minuto' : 'minutos'}`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return `há ${hours} ${hours === 1 ? 'hora' : 'horas'}`;
    const days = Math.floor(hours / 24);
    return `há ${days} ${days === 1 ? 'dia' : 'dias'}`;
}

function messageTime(iso: string): string {
    const date = new Date(iso);
    const sameDay = date.toDateString() === new Date().toDateString();
    return new Intl.DateTimeFormat('pt-PT', sameDay ? { hour: '2-digit', minute: '2-digit' } : { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(date);
}

async function scrollToEnd() {
    await nextTick();
    if (messagesBox.value) messagesBox.value.scrollTop = messagesBox.value.scrollHeight;
}

// GET /api/support-tickets/{id}/messages (conversa + cabeçalho do pedido)
async function load(scroll = false) {
    try {
        const res = await apiFetch(`/api/support-tickets/${props.ticketId}/messages`);
        if (res.status === 403 || res.status === 404) {
            loadError.value = 'Este pedido não existe ou não tens acesso a ele.';
            return;
        }
        if (!res.ok) throw new Error();
        const json = await res.json();
        const hadMessages = messages.value.length;
        ticket.value = json.ticket as ApiTicket;
        messages.value = json.data as ApiMessage[];
        loadError.value = '';
        if (scroll || messages.value.length !== hadMessages) scrollToEnd();
    } catch {
        if (!ticket.value) loadError.value = 'Não foi possível carregar a conversa. Tenta novamente.';
    }
}

// POST /api/support-tickets/{id}/messages
async function send() {
    const text = body.value.trim();
    sendError.value = '';
    if (!text) {
        sendError.value = 'Escreve uma mensagem primeiro.';
        return;
    }
    isSending.value = true;
    try {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
        const res = await apiFetch(`/api/support-tickets/${props.ticketId}/messages`, {
            method: 'POST',
            body: JSON.stringify({ body: text }),
        });
        if (!res.ok) {
            const json = await res.json().catch(() => ({}));
            sendError.value = json.message ?? 'Não foi possível enviar a mensagem.';
            await load();
            return;
        }
        body.value = '';
        await load(true);
    } catch {
        sendError.value = 'Não foi possível enviar a mensagem. Tenta novamente.';
    } finally {
        isSending.value = false;
    }
}

// Enter envia, Shift+Enter muda de linha
function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        send();
    }
}

// Atualização automática: de 5 em 5 segundos (e ao voltar à aba) volta a pedir a conversa,
// sem recarregar a página nem apagar o que está a ser escrito.
const REFRESH_MS = 5000;

function refresh() {
    if (document.visibilityState === 'visible' && !isSending.value) load();
}

onMounted(() => {
    load(true);
    refreshTimer = setInterval(refresh, REFRESH_MS);
    document.addEventListener('visibilitychange', refresh);
});

onBeforeUnmount(() => {
    clearInterval(refreshTimer);
    document.removeEventListener('visibilitychange', refresh);
});
</script>

<template>
    <Head :title="ticket ? `Pedido #${ticketNumber}` : 'Pedido de suporte'" />

    <main class="ticket-page patudo-page-shell">
        <div class="ticket-shell">
            <header class="ticket-header">
                <!-- o logo leva à página inicial, como nas outras páginas; quem está suspenso só tem acesso ao suporte -->
                <component
                    :is="isSuspended ? 'div' : Link"
                    class="ticket-brand"
                    v-bind="isSuspended ? {} : { href: '/', 'aria-label': 'Patudo, página inicial' }"
                >
                    <img :src="logoPatudo" alt="" width="42" height="42" />
                    <span>Patudo</span>
                </component>
                <div class="ticket-header-actions">
                    <span class="ticket-header-label">Ajuda e segurança</span>
                    <!-- quem está suspenso só tem acesso ao suporte: em vez de voltar, termina a sessão -->
                    <button
                        v-if="isSuspended"
                        class="btn btn-outline-danger d-inline-flex align-items-center gap-2"
                        type="button"
                        @click="logout"
                    >
                        <LogOut :size="16" aria-hidden="true" />
                        Terminar sessão
                    </button>
                    <Link v-else href="/support" class="btn btn-outline-primary d-inline-flex align-items-center gap-2 ticket-back">
                        <ArrowLeft :size="16" aria-hidden="true" />
                        Os meus pedidos
                    </Link>
                </div>
            </header>

            <p v-if="isSuspended" class="ticket-suspension" role="note">
                <ShieldAlert :size="18" aria-hidden="true" />
                <span>
                    A tua conta está suspensa<template v-if="formattedSuspensionEnd"> até {{ formattedSuspensionEnd }}</template>.
                    Continuas a poder falar com a equipa neste pedido.
                </span>
            </p>

            <section class="ticket-card" aria-labelledby="ticket-title">
                <p v-if="loadError" class="ticket-state">{{ loadError }}</p>
                <p v-else-if="!ticket" class="ticket-state">A carregar a conversa…</p>

                <template v-else>
                    <div class="ticket-card-head">
                        <div>
                            <p class="ticket-eyebrow">Pedido #{{ ticketNumber }}</p>
                            <h1 id="ticket-title">{{ ticket.subject }}</h1>
                            <p class="ticket-meta">Aberto {{ ago(ticket.created_at) }} · {{ ownerLine }}</p>
                        </div>
                        <span class="ticket-status" :class="statusInfo[ticket.status].className">
                            <i class="dot" aria-hidden="true"></i>{{ statusInfo[ticket.status].label }}
                        </span>
                    </div>

                    <div ref="messagesBox" class="ticket-messages" aria-live="polite">
                        <div
                            v-for="(m, i) in messages"
                            :key="m.id ?? `description-${i}`"
                            class="ticket-message"
                            :class="m.is_admin ? 'from-team' : 'from-me'"
                        >
                            <div v-if="m.is_admin" class="team-avatar" aria-hidden="true">
                                <PawPrint :size="15" />
                            </div>
                            <div class="ticket-message-content">
                                <div class="ticket-bubble">{{ m.body }}</div>
                                <small class="ticket-message-meta">
                                    {{ m.is_admin ? 'Equipa Patudo' : 'Tu' }} · {{ messageTime(m.created_at) }}
                                </small>
                            </div>
                        </div>
                    </div>

                    <form v-if="!isLocked" class="ticket-composer" @submit.prevent="send">
                        <label for="ticket-reply" class="visually-hidden">Escreve a tua mensagem</label>
                        <textarea
                            id="ticket-reply"
                            v-model="body"
                            class="form-control"
                            rows="2"
                            :maxlength="MAX_LENGTH"
                            placeholder="Escreve a tua mensagem…"
                            @keydown="onKeydown"
                            @input="sendError = ''"
                        ></textarea>
                        <div class="ticket-composer-foot">
                            <small class="ticket-count">{{ body.length }} / {{ MAX_LENGTH }}</small>
                            <small v-if="sendError" class="ticket-error" role="alert">{{ sendError }}</small>
                            <button class="btn btn-primary ticket-send" type="submit" :disabled="isSending">
                                {{ isSending ? 'A enviar…' : 'Enviar' }}
                                <Send :size="15" aria-hidden="true" />
                            </button>
                        </div>
                    </form>

                    <div v-else class="ticket-locked">
                        <span>
                            <Lock :size="16" aria-hidden="true" />
                            {{
                                ticket.status === 'closed'
                                    ? 'Este pedido foi fechado pela equipa e já não aceita mensagens.'
                                    : 'Este pedido foi arquivado e já não aceita mensagens.'
                            }}
                        </span>
                        <Link href="/support" class="btn btn-outline-primary">Abrir novo pedido</Link>
                    </div>
                </template>
            </section>
        </div>
    </main>
</template>

<style scoped>
.ticket-page {
    min-height: 100vh;
    padding: 24px clamp(18px, 5vw, 72px);
    color: #2e1d14;
}

.ticket-shell {
    width: min(100%, 820px);
    margin: 0 auto;
}

.ticket-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding-bottom: 20px;
    border-bottom: 1px solid rgba(122, 102, 87, 0.2);
}

.ticket-brand {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 1.35rem;
    font-weight: 800;
    letter-spacing: -0.04em;
    color: inherit;
    text-decoration: none;
}

.ticket-brand img {
    display: block;
    object-fit: contain;
}

.ticket-header-actions {
    display: flex;
    align-items: center;
    gap: 20px;
}

.ticket-header-label {
    color: #7a6657;
    font-size: 0.9rem;
    font-weight: 600;
}

.ticket-back {
    border-radius: 999px;
}

.ticket-suspension {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin: 24px 0 0;
    padding: 13px 15px;
    border-radius: 12px;
    background: #fff1e8;
    color: #75421f;
    font-size: 0.9rem;
    line-height: 1.55;
}

.ticket-suspension :deep(svg) {
    flex-shrink: 0;
    margin-top: 2px;
}

.ticket-card {
    margin: 28px 0 24px;
    overflow: hidden;
    border: 1px solid rgba(122, 102, 87, 0.16);
    border-radius: 24px;
    background: #ffffff;
    box-shadow: 0 18px 50px rgba(46, 29, 20, 0.08);
}

.ticket-state {
    margin: 0;
    padding: 36px 24px;
    color: #7a6657;
    text-align: center;
}

.ticket-card-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    padding: 22px 26px;
    border-bottom: 1px solid rgba(122, 102, 87, 0.14);
}

.ticket-eyebrow {
    margin: 0 0 4px;
    color: #a04a24;
    font-size: 0.74rem;
    font-weight: 800;
    letter-spacing: 0.1em;
    text-transform: uppercase;
}

.ticket-card-head h1 {
    margin: 0 0 6px;
    font-size: 1.45rem;
    font-weight: 800;
    letter-spacing: -0.03em;
}

.ticket-meta {
    margin: 0;
    color: #7a6657;
    font-size: 0.85rem;
}

.ticket-status {
    display: inline-flex;
    flex-shrink: 0;
    align-items: center;
    gap: 8px;
    padding: 5px 16px;
    border: 1.5px solid currentColor;
    border-radius: 999px;
    font-size: 0.78rem;
    font-weight: 700;
}

.ticket-status .dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background-color: currentColor;
}

.ticket-status.is-open {
    color: #15803d;
}

.ticket-status.is-progress {
    color: #a16207;
}

.ticket-status.is-closed {
    color: #b91c1c;
}

.ticket-status.is-archived {
    color: #6b7280;
}

.ticket-messages {
    display: flex;
    flex-direction: column;
    gap: 14px;
    max-height: 55vh;
    overflow-y: auto;
    padding: 22px 26px;
    background: #fffdfb;
}

.ticket-message {
    display: flex;
    align-items: flex-end;
    gap: 8px;
    max-width: 80%;
}

.ticket-message.from-me {
    align-self: flex-end;
    text-align: right;
}

.ticket-message.from-team {
    align-self: flex-start;
}

.team-avatar {
    display: grid;
    flex-shrink: 0;
    width: 30px;
    height: 30px;
    place-items: center;
    border-radius: 50%;
    background: #ffedd5;
    color: #c2410c;
}

.ticket-bubble {
    padding: 11px 15px;
    border-radius: 18px;
    font-size: 0.95rem;
    line-height: 1.55;
    text-align: left;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.from-me .ticket-bubble {
    border-bottom-right-radius: 5px;
    background: #c2410c;
    color: #ffffff;
}

.from-team .ticket-bubble {
    border-bottom-left-radius: 5px;
    background: #f6efe9;
    color: #2e1d14;
}

.ticket-message-meta {
    display: block;
    margin-top: 4px;
    color: #9a8677;
    font-size: 0.74rem;
}

.ticket-composer {
    padding: 18px 26px 22px;
    border-top: 1px solid rgba(122, 102, 87, 0.14);
}

.ticket-composer .form-control {
    min-height: 64px;
    border-color: rgba(122, 102, 87, 0.25);
    border-radius: 12px;
    padding: 12px 14px;
    color: #2e1d14;
    resize: vertical;
}

.ticket-composer-foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 10px;
}

.ticket-count {
    color: #9a8677;
}

.ticket-error {
    flex: 1;
    color: #b91c1c;
}

.ticket-send {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-left: auto;
    border-radius: 999px;
    padding: 8px 24px;
    font-weight: 700;
}

.ticket-locked {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 18px 26px;
    border-top: 1px solid rgba(122, 102, 87, 0.14);
    background: #faf5f0;
    color: #705c4d;
    font-size: 0.9rem;
}

.ticket-locked span {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.ticket-locked .btn {
    flex-shrink: 0;
    border-radius: 999px;
}

@media (max-width: 575.98px) {
    .ticket-header-label {
        display: none;
    }

    .ticket-card-head,
    .ticket-locked {
        flex-direction: column;
    }

    .ticket-message {
        max-width: 92%;
    }
}
</style>
