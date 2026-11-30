<!-- Página do administrador para responder aos pedidos de ajuda (dados de /api/admin/support-tickets). -->
<!-- Admin page to answer help requests (data from /api/admin/support-tickets). -->
<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronRight, Search } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import logoPatudo from '../../../../assets/logoPatudo.svg';

type Status = 'open' | 'in_progress' | 'archived' | 'closed';
type Tab = 'open' | 'archived' | 'closed';

interface Message {
    fromAdmin: boolean;
    body: string;
    time: string;
    authorName: string;
}

interface Ticket {
    id: number;
    userId: number;
    subject: string; // texto curto na lista
    title: string; // título no detalhe
    userName: string;
    role: string;
    suspended: boolean;
    listAgo: string; // "há 2 h"
    detailAgo: string; // "há 2 horas"
    status: Status;
    isNew: boolean;
    claimantName: string | null;
    messages: Message[];
}

interface ApiUser {
    id: number;
    name: string;
    type?: 'admin' | 'petsitter' | 'owner';
    is_petsitter?: boolean;
    account_status?: string;
}

interface ApiMessage {
    body: string;
    is_admin: boolean;
    author: { id: number; name: string } | null;
    created_at: string;
}

interface ApiTicket {
    id: number;
    user_id: number;
    subject: string;
    status: Status;
    created_at: string;
    creator?: ApiUser | null;
    user?: ApiUser | null;
    claimant?: { id: number; name: string } | null;
    messages?: ApiMessage[];
}

// ---------- API ----------
function getXsrf(): string {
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
            'X-XSRF-TOKEN': getXsrf(),
            ...options.headers,
        },
    });
}

// "há 2 h" (lista) e "há 2 horas" (detalhe)
function ago(iso: string, long: boolean): string {
    const minutes = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 60000));
    if (minutes < 1) return 'agora';
    if (minutes < 60) return long ? `há ${minutes} ${minutes === 1 ? 'minuto' : 'minutos'}` : `há ${minutes} min`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return long ? `há ${hours} ${hours === 1 ? 'hora' : 'horas'}` : `há ${hours} h`;
    const days = Math.floor(hours / 24);
    if (days < 7) return `há ${days} ${days === 1 ? 'dia' : 'dias'}`;
    const weeks = Math.floor(days / 7);
    return `há ${weeks} ${weeks === 1 ? 'semana' : 'semanas'}`;
}

function roleLabel(user?: ApiUser | null): string {
    if (!user) return '';
    if (user.type === 'admin') return 'Administrador';
    return user.type === 'petsitter' || user.is_petsitter ? 'Cuidador' : 'Dono';
}

function toTicket(t: ApiTicket): Ticket {
    const user = t.user ?? t.creator ?? null;
    return {
        id: t.id,
        userId: user?.id ?? t.user_id,
        subject: t.subject,
        title: t.subject,
        userName: user?.name ?? 'Utilizador',
        role: roleLabel(user),
        suspended: user?.account_status === 'suspended',
        listAgo: ago(t.created_at, false),
        detailAgo: ago(t.created_at, true),
        status: t.status,
        isNew: t.status === 'open',
        claimantName: t.claimant?.name ?? null,
        messages: (t.messages ?? []).map((m) => ({
            fromAdmin: m.is_admin,
            body: m.body,
            time: new Date(m.created_at).toLocaleTimeString('pt-PT', { hour: '2-digit', minute: '2-digit' }),
            authorName: m.author?.name ?? '',
        })),
    };
}

const tickets = ref<Ticket[]>([]);
const detail = ref<Ticket | null>(null);
const counts = ref<Record<Tab, number>>({ open: 0, archived: 0, closed: 0 });
const loading = ref(false);
const sending = ref(false);
const error = ref('');

const inertiaPage = usePage();

const menu = computed(() => [
    { label: 'Utilizadores', href: '/admin/users' },
    { label: 'Verificações', href: '/admin/petsitters/pending', badge: inertiaPage.props.adminCounts?.pending_petsitters },
    { label: 'Reservas', href: '/admin/bookings' },
    { label: 'Avaliações', href: '/admin/reviews' },
    { label: 'Denúncias', href: '/admin/reports', badge: inertiaPage.props.adminCounts?.open_reports },
    { label: 'Suporte', href: '/admin/support', active: true, badge: inertiaPage.props.adminCounts?.open_support },
    { label: 'Definições', href: '/admin/settings' },
]);

const tabs: { key: Tab; label: string }[] = [
    { key: 'open', label: 'Abertos' },
    { key: 'archived', label: 'Arquivados' },
    { key: 'closed', label: 'Fechados' },
];

const statusLabels: Record<Status, string> = { open: 'Aberto', in_progress: 'Em curso', archived: 'Arquivado', closed: 'Fechado' };

const tab = ref<Tab>('open');
const search = ref('');
const selectedId = ref<number | null>(null);
const reply = ref('');
const messagesBox = ref<HTMLElement | null>(null);

// os separadores e a pesquisa são feitos no servidor
const filtered = computed(() => tickets.value);

const selected = computed(() => (detail.value && detail.value.id === selectedId.value ? detail.value : null));

// fechado ou arquivado não aceita mensagens
const isLocked = computed(() => !selected.value || ['closed', 'archived'].includes(selected.value.status));

const userSubtitle = (t: Ticket) => (t.suspended ? `${t.role} · Conta suspensa` : t.role);

// GET /api/admin/support-tickets (separador, pesquisa e contadores)
// silent: atualização automática (sem "A carregar..." nem mensagem de erro)
async function loadList(keepSelection = false, silent = false) {
    if (!silent) {
        loading.value = true;
        error.value = '';
    }
    try {
        const params = new URLSearchParams({ tab: tab.value, per_page: '50' });
        if (search.value.trim()) params.set('search', search.value.trim());
        const res = await apiFetch(`/api/admin/support-tickets?${params}`);
        if (!res.ok) throw new Error();
        const json = await res.json();
        tickets.value = (json.data as ApiTicket[]).map(toTicket);
        counts.value = json.counts;
        if (!keepSelection || !tickets.value.some((t) => t.id === selectedId.value)) {
            const first = tickets.value[0];
            if (first) {
                await select(first);
            } else {
                selectedId.value = null;
                detail.value = null;
            }
        }
    } catch {
        if (!silent) error.value = 'Não foi possível carregar os pedidos.';
    } finally {
        if (!silent) loading.value = false;
    }
}

// GET /api/admin/support-tickets/{id} (utilizador, responsável e conversa)
async function loadDetail(id: number) {
    const res = await apiFetch(`/api/admin/support-tickets/${id}`);
    if (!res.ok) throw new Error();
    detail.value = toTicket((await res.json()).data as ApiTicket);
}

function setTab(key: Tab) {
    tab.value = key;
    loadList();
}

let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadList(), 300);
});

async function scrollToEnd() {
    await nextTick();
    if (messagesBox.value) messagesBox.value.scrollTop = messagesBox.value.scrollHeight;
}

async function select(t: Ticket) {
    selectedId.value = t.id;
    reply.value = '';
    try {
        await loadDetail(t.id);
    } catch {
        error.value = 'Não foi possível abrir o pedido.';
    }
    scrollToEnd();
}

// ações sobre o pedido selecionado; depois recarrega o detalhe e a lista (os contadores mudam)
async function ticketAction(url: string, body?: object): Promise<boolean> {
    const t = selected.value;
    if (!t) return false;
    sending.value = true;
    error.value = '';
    try {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
        const res = await apiFetch(url, { method: 'POST', body: body ? JSON.stringify(body) : undefined });
        if (!res.ok) {
            const json = await res.json().catch(() => ({}));
            throw new Error(json.message);
        }
        await loadDetail(t.id);
        await loadList(true);
        scrollToEnd();
        return true;
    } catch (e) {
        error.value = (e as Error).message || 'Não foi possível concluir a ação.';
        return false;
    } finally {
        sending.value = false;
    }
}

// POST /api/support-tickets/{id}/messages (a primeira resposta passa o pedido a "Em curso", sem assumir)
async function sendReply() {
    const t = selected.value;
    const body = reply.value.trim();
    if (!t || !body || isLocked.value) return;
    if (await ticketAction(`/api/support-tickets/${t.id}/messages`, { body })) reply.value = '';
}

// POST /api/support-tickets/{id}/claim ("Assumir": fica como responsável)
function claimTicket() {
    if (selected.value) ticketAction(`/api/support-tickets/${selected.value.id}/claim`);
}

// POST /api/admin/support-tickets/{id}/archive
function archiveTicket() {
    if (selected.value) ticketAction(`/api/admin/support-tickets/${selected.value.id}/archive`);
}

// POST /api/support-tickets/{id}/close
function closeTicket() {
    if (selected.value) ticketAction(`/api/support-tickets/${selected.value.id}/close`);
}

// Atualização automática: de 5 em 5 segundos (e ao voltar à aba) volta a pedir a lista e a conversa aberta,
// sem recarregar a página nem mexer na resposta que está a ser escrita.
const REFRESH_MS = 5000;
let refreshTimer: ReturnType<typeof setInterval> | undefined;
let refreshing = false;

async function refresh() {
    if (document.visibilityState !== 'visible' || sending.value || loading.value || refreshing) return;
    refreshing = true;
    const openId = selectedId.value;
    const before = detail.value?.messages.length ?? 0;
    try {
        await loadList(true, true);
        // a lista pode ter mudado o pedido selecionado (ex.: outro admin arquivou-o)
        if (openId !== null && selectedId.value === openId) {
            await loadDetail(openId);
            if ((detail.value?.messages.length ?? 0) > before) scrollToEnd();
        }
    } catch {
        // falhas pontuais ficam para a próxima atualização
    } finally {
        refreshing = false;
    }
}

function onVisibilityChange() {
    if (document.visibilityState === 'visible') refresh();
}

onMounted(() => {
    loadList();
    refreshTimer = setInterval(refresh, REFRESH_MS);
    document.addEventListener('visibilitychange', onVisibilityChange);
});

onBeforeUnmount(() => {
    clearInterval(refreshTimer);
    document.removeEventListener('visibilitychange', onVisibilityChange);
});

const logout = () => router.post('/logout');
</script>

<template>
    <Head title="Suporte" />

    <div class="patudo-admin-shell">
        <aside class="patudo-navbar" aria-label="Menu de administração">
            <Link class="navbar-brand fw-bold fs-3 d-flex align-items-center gap-2" href="/">
                <img :src="logoPatudo" alt="Patudo" width="70" height="70" />
                <span>Patudo</span>
            </Link>

            <div class="navbar-section-title">Administração</div>

            <nav class="navbar-nav">
                <Link
                    v-for="item in menu"
                    :key="item.href"
                    :href="item.href"
                    class="navbar-link"
                    :class="{ active: item.active }"
                    :aria-current="item.active ? 'page' : undefined"
                >
                    <span>{{ item.label }}</span>
                    <span v-if="item.badge" class="navbar-badge">{{ item.badge }}</span>
                </Link>
            </nav>

            <div class="navbar-footer">
                <button type="button" class="navbar-link logout w-100 border-0 bg-transparent text-start" @click="logout">
                    Terminar sessão
                </button>
            </div>
        </aside>

        <main class="patudo-content admin-main">
            <header class="main-header">
                <h1>Suporte</h1>
                <div class="admin-user">
                    <span>Administrador</span>
                    <div class="avatar avatar-admin"></div>
                </div>
            </header>

            <div class="toolbar">
                <div class="tabs">
                    <button
                        v-for="t in tabs"
                        :key="t.key"
                        type="button"
                        class="tab"
                        :class="{ active: tab === t.key }"
                        @click="setTab(t.key)"
                    >
                        {{ t.label }} ({{ counts[t.key] }})
                    </button>
                </div>
                <label class="search">
                    <Search :size="22" />
                    <input v-model="search" type="text" placeholder="Pesquisar pedido" />
                </label>
            </div>

            <div class="content">
                <div class="list-col">
                    <p v-if="error" class="state text-danger">{{ error }}</p>
                    <p v-if="loading && filtered.length === 0" class="state">A carregar...</p>
                    <p v-else-if="filtered.length === 0" class="state">Não existem pedidos nesta lista.</p>
                    <button
                        v-for="t in filtered"
                        :key="t.id"
                        type="button"
                        class="list-item"
                        :class="{ selected: t.id === selectedId }"
                        @click="select(t)"
                    >
                        <div class="list-text">
                            <strong>{{ t.subject }}</strong>
                            <small>{{ t.userName }} · {{ t.listAgo }}</small>
                        </div>
                        <span v-if="t.isNew" class="badge-new">Nova</span>
                        <ChevronRight v-else :size="24" />
                    </button>
                </div>

                <section class="detail">
                    <template v-if="selected">
                        <div class="detail-head">
                            <div class="detail-title">
                                <h2>{{ selected.title }}</h2>
                                <small>Pedido #{{ String(selected.id).padStart(4, '0') }} · {{ selected.detailAgo }}</small>
                            </div>
                            <span class="status-pill" :class="`status-pill--${selected.status}`">
                                <i class="dot"></i>{{ statusLabels[selected.status] }}
                            </span>
                        </div>

                        <div class="user-card">
                            <div class="avatar avatar-user"></div>
                            <div class="user-text">
                                <strong>{{ selected.userName }}</strong>
                                <small>{{ userSubtitle(selected) }}</small>
                                <small>Responsável: {{ selected.claimantName ?? 'ninguém assumiu' }}</small>
                            </div>
                            <Link :href="`/admin/users/${selected.userId}`" class="view-account">Ver conta ›</Link>
                        </div>

                        <div ref="messagesBox" class="messages">
                            <div v-for="(m, i) in selected.messages" :key="i" class="message-row" :class="{ mine: m.fromAdmin }">
                                <div class="bubble" :class="{ mine: m.fromAdmin }">{{ m.body }}</div>
                                <small class="meta">{{ m.fromAdmin ? `Administração · ${m.authorName}` : 'Utilizador' }} · {{ m.time }}</small>
                            </div>
                        </div>

                        <label class="reply-label" for="reply">Responder ao utilizador</label>
                        <textarea
                            id="reply"
                            v-model="reply"
                            class="reply-box"
                            rows="2"
                            placeholder="Escreve a tua resposta..."
                            maxlength="2000"
                            :disabled="isLocked"
                        ></textarea>

                        <div class="actions">
                            <button
                                v-if="!selected.claimantName && !isLocked"
                                type="button"
                                class="btn-outline"
                                :disabled="sending"
                                @click="claimTicket"
                            >
                                Assumir
                            </button>
                            <button type="button" class="btn-outline" :disabled="isLocked || sending" @click="archiveTicket">
                                Arquivar
                            </button>
                            <button type="button" class="btn-outline" :disabled="selected.status === 'closed' || sending" @click="closeTicket">
                                Fechar pedido
                            </button>
                            <button
                                type="button"
                                class="btn-solid"
                                :disabled="isLocked || sending || !reply.trim()"
                                @click="sendReply"
                            >
                                Responder
                            </button>
                        </div>
                    </template>
                    <p v-else class="state">Seleciona um pedido para ver os detalhes.</p>
                </section>
            </div>
        </main>
    </div>
</template>

<style scoped>
.patudo-admin-shell {
    display: flex;
    min-height: 100vh;
    background-color: rgba(var(--bs-light-rgb), 0.25);
    background-image:
        radial-gradient(circle at 0% 0%, rgba(194, 65, 12, 0.12) 0%, transparent 32%),
        radial-gradient(circle at 100% 100%, rgba(249, 115, 22, 0.25) 0%, transparent 35%);
    color: #2e1d14;
}

.patudo-navbar {
    width: 200px;
    min-width: 200px;
    height: 100vh;
    position: sticky;
    top: 0;
    z-index: 1;
    background-color: #ffffff;
    border-right: 1px solid var(--patudo-laranjaVivo);
    display: flex;
    flex-direction: column;
    padding: 1rem;
}

.patudo-navbar .navbar-brand {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.5rem;
    margin-bottom: 1.5rem;
    text-decoration: none;
    color: var(--patudo-castanhoDark);
}

.patudo-navbar .navbar-brand img {
    width: 36px;
    height: 36px;
    object-fit: contain;
}

.patudo-navbar .navbar-section-title {
    font-size: 0.7rem;
    text-transform: uppercase;
    color: var(--patudo-castanhoMid);
    font-weight: 600;
    padding: 0 0.5rem;
    margin-bottom: 0.75rem;
}

.patudo-navbar .navbar-nav {
    display: flex;
    flex-direction: column;
    gap: 0.35rem;
}

.patudo-navbar .navbar-link {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    padding: 0.65rem 1rem;
    border-radius: 25px;
    color: var(--patudo-castanhoDark);
    text-decoration: none;
    font-size: 0.85rem;
    font-weight: 600;
    transition:
        background-color 0.2s ease,
        color 0.2s ease;
}

.patudo-navbar .navbar-link:hover {
    background-color: rgba(194, 65, 12, 0.08);
    color: var(--patudo-terracota);
}

.patudo-navbar .navbar-link.active,
.patudo-navbar .navbar-link.active:hover {
    background-color: var(--patudo-castanhoDark);
    color: #ffffff;
}

.patudo-navbar .navbar-badge {
    background-color: var(--patudo-terracota);
    color: #ffffff;
    font-size: 0.7rem;
    font-weight: 700;
    min-width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    padding: 0 0.4rem;
}

.patudo-navbar .navbar-footer {
    margin-top: auto;
    padding-top: 1rem;
    border-top: 1px solid var(--patudo-laranjaVivo);
}

.patudo-navbar .navbar-link.logout {
    justify-content: flex-start;
}

.patudo-content {
    flex: 1;
    min-width: 0;
}

.admin-main {
    flex: 1;
    min-width: 0;
    padding: 30px 28px 24px;
}

.main-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
}

h1 {
    font-size: 2rem;
    font-weight: 700;
    margin: 0;
}

.admin-user {
    display: flex;
    align-items: center;
    gap: 14px;
    font-size: 0.8rem;
    font-weight: 700;
}

.avatar {
    border-radius: 50%;
    background-color: #fed7aa;
    flex-shrink: 0;
}

.avatar-admin {
    width: 34px;
    height: 34px;
    border: 1.5px solid #2e1d14;
}

.avatar-user {
    width: 36px;
    height: 36px;
    border: 1.5px solid #c2410c;
}

.toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin: 22px 0 16px;
}

.tabs {
    display: flex;
    gap: 10px;
}

.tab {
    border: 1.5px solid #c2410c;
    background-color: #fffaf5;
    color: #2e1d14;
    border-radius: 999px;
    padding: 7px 18px;
    font-size: 0.75rem;
    font-weight: 700;
    white-space: nowrap;
}

.tab.active {
    background-color: #c2410c;
    border-color: #c2410c;
    color: #fff;
}

.search {
    display: flex;
    align-items: center;
    gap: 8px;
    border: 1.5px solid #c2410c;
    background-color: #fffaf5;
    border-radius: 999px;
    padding: 6px 16px;
    width: 300px;
}

.search input {
    border: 0;
    outline: 0;
    background: transparent;
    font-size: 0.75rem;
    width: 100%;
}

.content {
    display: grid;
    grid-template-columns: minmax(0, 0.95fr) minmax(0, 1.45fr);
    gap: 28px;
    align-items: start;
}

.list-col {
    min-width: 0;
}

.list-item {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    background-color: #fffaf5;
    border: 1.5px solid #f3d0b4;
    border-radius: 12px;
    padding: 11px 14px;
    margin-bottom: 6px;
    text-align: left;
    color: inherit;
}

.list-item.selected {
    border-color: #5b4638;
    background-color: #fff;
}

.list-text {
    flex: 1;
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.list-text strong {
    font-size: 0.82rem;
    font-weight: 700;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.list-text small {
    font-size: 0.62rem;
    color: #5b4638;
}

.badge-new {
    background-color: #c2410c;
    color: #fff;
    font-size: 0.65rem;
    font-weight: 700;
    border-radius: 999px;
    padding: 3px 14px;
}

.state {
    font-size: 0.8rem;
    color: #7a6657;
    text-align: center;
    padding: 16px 0;
    margin: 0;
}

.detail {
    min-width: 0;
    background-color: #fff;
    border: 1.5px solid #f97345;
    border-radius: 18px;
    padding: 18px 22px;
}

.detail-head {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding-bottom: 12px;
    border-bottom: 1px solid #f3b78a;
}

.detail-title {
    flex: 1;
    display: flex;
    flex-direction: column;
}

.detail-title h2 {
    font-size: 1.05rem;
    font-weight: 700;
    margin: 0;
}

.detail-title small {
    font-size: 0.68rem;
    color: #5b4638;
}

.status-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border-radius: 999px;
    padding: 5px 20px;
    font-size: 0.72rem;
    font-weight: 700;
}

.status-pill--open {
    border: 1.5px solid #15803d;
    color: #15803d;
}

.status-pill--in_progress {
    border: 1.5px solid #a16207;
    color: #a16207;
}

.status-pill--archived {
    border: 1.5px solid #6b7280;
    color: #6b7280;
}

.status-pill--closed {
    border: 1.5px solid #b91c1c;
    color: #b91c1c;
}

.dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background-color: currentColor;
}

.user-card {
    display: flex;
    align-items: center;
    gap: 12px;
    border: 1.5px solid #f3b78a;
    border-radius: 12px;
    padding: 10px 14px;
    margin: 14px 0 18px;
}

.user-text {
    flex: 1;
    display: flex;
    flex-direction: column;
}

.user-text strong {
    font-size: 0.82rem;
    font-weight: 700;
}

.user-text small {
    font-size: 0.65rem;
    color: #5b4638;
}

.view-account {
    display: inline-block;
    background: none;
    border: 0;
    color: #c2410c;
    font-size: 0.65rem;
    font-weight: 700;
    text-decoration: underline;
    cursor: pointer;
}

.messages {
    display: flex;
    flex-direction: column;
    gap: 14px;
    max-height: 280px;
    overflow-y: auto;
    padding: 2px 2px 8px;
}

.message-row {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 5px;
}

.message-row.mine {
    align-items: flex-end;
}

.bubble {
    max-width: 75%;
    background-color: #fffaf5;
    border: 1.5px solid #f3d0b4;
    border-radius: 12px;
    padding: 12px 16px;
    font-size: 0.75rem;
    line-height: 1.5;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.bubble.mine {
    background-color: #c2410c;
    border-color: #c2410c;
    color: #fff;
}

.meta {
    font-size: 0.6rem;
    color: #5b4638;
}

.reply-label {
    display: block;
    font-size: 0.7rem;
    font-weight: 700;
    margin: 22px 0 8px;
}

.reply-box {
    width: 100%;
    resize: none;
    background-color: #fffaf5;
    border: 1.5px solid #c2410c;
    border-radius: 8px;
    padding: 10px 12px;
    font-size: 0.75rem;
    color: #2e1d14;
}

.reply-box::placeholder {
    color: #8a7a6c;
}

.reply-box:disabled {
    opacity: 0.6;
}

.actions {
    display: flex;
    justify-content: space-between;
    margin-top: 20px;
}

.btn-outline,
.btn-solid {
    border: 1.5px solid #c2410c;
    border-radius: 999px;
    padding: 10px 28px;
    font-size: 0.78rem;
    font-weight: 700;
}

.btn-outline {
    background-color: #fffaf5;
    color: #c2410c;
}

.btn-solid {
    background-color: #c2410c;
    color: #fff;
    padding: 10px 40px;
}

.btn-outline:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

button:focus-visible,
textarea:focus-visible {
    outline: 2px solid #2e1d14;
    outline-offset: 2px;
}

@media (max-width: 900px) {
    .admin-main {
        padding: 24px 18px;
    }

    .toolbar {
        align-items: stretch;
        flex-direction: column;
    }

    .tabs {
        flex-wrap: wrap;
    }

    .search {
        width: 100%;
    }

    .content {
        grid-template-columns: minmax(0, 1fr);
    }

    .list-col {
        width: 100%;
    }

    .detail {
        padding: 16px;
    }
}

@media (max-width: 767px) {
    .patudo-admin-shell {
        flex-direction: column;
    }

    .patudo-navbar {
        position: static;
        width: auto;
        min-width: 0;
        height: auto;
        border-right: 0;
        border-bottom: 1px solid var(--patudo-laranjaVivo);
    }

    .patudo-navbar .navbar-nav {
        flex-direction: row;
        flex-wrap: wrap;
    }

    .patudo-navbar .navbar-footer {
        display: none;
    }
}
</style>