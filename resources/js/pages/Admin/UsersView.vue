<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Check, ChevronDown, ChevronLeft, ChevronRight, Clock, Search, X } from '@lucide/vue';
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import logoPatudo from '@/../../assets/logoPatudo.svg';

type AccountStatus = 'active' | 'pending' | 'suspended' | 'banned';
type UserType = 'owner' | 'petsitter' | 'admin';

interface AdminUser {
    id: number;
    name: string;
    email: string;
    avatar_url: string;
    location: string | null;
    type: UserType;
    account_status: AccountStatus;
    created_at: string;
}

interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

// ---------- Constantes ----------
// `badge` é a chave em `adminCounts` (props partilhadas do Inertia). O número só aparece se for maior que 0.
const navigation: { label: string; href: string; badge?: string }[] = [
    { label: 'Utilizadores', href: '/admin/users' },
    { label: 'Verificações', href: '/admin/petsitters/pending', badge: 'pending_petsitters' },
    { label: 'Reservas', href: '/admin/bookings' },
    { label: 'Avaliações', href: '/admin/reviews' },
    { label: 'Denúncias', href: '/admin/reports', badge: 'open_reports' },
    { label: 'Suporte', href: '/admin/support', badge: 'open_support' },
    { label: 'Definições', href: '/admin/settings' },
];

const typeFilters: { label: string; value: UserType | '' }[] = [
    { label: 'Todos', value: '' },
    { label: 'Donos', value: 'owner' },
    { label: 'Cuidadores', value: 'petsitter' },
];

const typeLabel: Record<UserType, string> = { owner: 'Dono', petsitter: 'Cuidador', admin: 'Administrador' };

const statusLabel: Record<AccountStatus, string> = { active: 'Ativo', pending: 'Pendente', suspended: 'Suspenso', banned: 'Banido' };
const statusIcon = { active: Check, pending: Clock, suspended: X, banned: X };

const shortDate: Intl.DateTimeFormatOptions = { day: '2-digit', month: '2-digit', year: 'numeric' };

// ---------- Helpers ----------
function formatDate(value?: string | null, options: Intl.DateTimeFormatOptions = { dateStyle: 'medium' }) {
    if (!value) return '—';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '—' : new Intl.DateTimeFormat('pt-PT', options).format(date);
}

const errorMessage = (error: unknown, fallback: string) => (error instanceof Error ? error.message : fallback);

/** GET à API. Lança um Error com a mensagem da API. */
async function api<T>(url: string): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error(payload.message ?? 'Não foi possível concluir o pedido.');
    }
    return payload as T;
}

// ---------- Lista ----------
const page = usePage();
const isActive = (href: string) => page.url.startsWith(href);
const counts = computed(() => (page.props.adminCounts ?? {}) as Record<string, number>);
const badgeCount = (key?: string) => (key ? (counts.value[key] ?? 0) : 0);

const adminUser = computed(() => page.props.auth?.user ?? null);
const adminName = computed(() => adminUser.value?.name ?? 'Administrador');
const adminAvatar = computed(
    () => adminUser.value?.avatar || adminUser.value?.avatar_url || null,
);

const users = ref<AdminUser[]>([]);
const meta = ref<PaginationMeta>({ current_page: 1, last_page: 1, per_page: 8, total: 0, from: null, to: null });
const initialParams = new URLSearchParams(
    typeof window === 'undefined' ? new URL(page.url, 'http://localhost').search : window.location.search,
);
const initialType = initialParams.get('type') ?? '';
const initialStatus = initialParams.get('status') ?? '';
const filters = reactive({
    search: initialParams.get('search') ?? '',
    type: (typeFilters.some((filter) => filter.value === initialType) ? initialType : '') as UserType | '',
    status: (['active', 'pending', 'suspended', 'banned'].includes(initialStatus) ? initialStatus : '') as AccountStatus | '',
    page: Math.max(1, Number.parseInt(initialParams.get('page') ?? '1', 10) || 1),
});
const loading = ref(true);
const loadError = ref('');
let searchTimer: ReturnType<typeof setTimeout> | undefined;

function filterParams() {
    const params = new URLSearchParams();
    if (filters.page > 1) params.set('page', String(filters.page));
    if (filters.search.trim()) params.set('search', filters.search.trim());
    if (filters.type) params.set('type', filters.type);
    if (filters.status) params.set('status', filters.status);
    return params;
}

function updateListUrl() {
    const query = filterParams().toString();
    const url = `/admin/users${query ? `?${query}` : ''}`;
    if (typeof window !== 'undefined' && `${window.location.pathname}${window.location.search}` !== url) {
        window.history.replaceState(window.history.state, '', url);
    }
}

function userDetailHref(userId: number) {
    const query = filterParams().toString();
    return `/admin/users/${userId}${query ? `?${query}` : ''}`;
}

async function loadUsers() {
    loading.value = true;
    loadError.value = '';
    const params = filterParams();
    updateListUrl();
    try {
        const payload = await api<{ data: AdminUser[]; meta: PaginationMeta }>(`/api/admin/users?${params}`);
        users.value = payload.data;
        meta.value = payload.meta;
    } catch (e) {
        loadError.value = errorMessage(e, 'Não foi possível carregar os utilizadores.');
    } finally {
        loading.value = false;
    }
}

function goTo(target: number) {
    if (target < 1 || target > meta.value.last_page || target === filters.page) return;
    filters.page = target;
    updateListUrl();
    void loadUsers();
}

watch(
    () => [filters.search, filters.type, filters.status],
    () => {
        clearTimeout(searchTimer);
        filters.page = 1;
        updateListUrl();
        searchTimer = setTimeout(() => {
            void loadUsers();
        }, 300);
    },
);

const tableMessage = computed(() =>
    loading.value
        ? 'A carregar utilizadores…'
        : loadError.value || (users.value.length ? '' : 'Não foram encontrados utilizadores com estes critérios.'),
);

const rangeLabel = computed(() => {
    if (meta.value.total === 0) return '0 utilizadores';
    const total = new Intl.NumberFormat('pt-PT').format(meta.value.total);
    return `A mostrar ${meta.value.from ?? 1}–${meta.value.to ?? meta.value.total} de ${total}`;
});

const pageNumbers = computed(() => {
    const first = Math.max(1, meta.value.current_page - 2);
    const last = Math.min(meta.value.last_page, first + 2);
    return Array.from({ length: Math.max(0, last - first + 1) }, (_, i) => first + i);
});
const lastShown = computed(() => pageNumbers.value[pageNumbers.value.length - 1] ?? 1);

onMounted(() => void loadUsers());
onUnmounted(() => clearTimeout(searchTimer));
</script>

<template>
    <Head title="Utilizadores" />

    <div class="admin-shell patudo-page-shell patudo-admin-shell">
        <aside class="patudo-navbar" aria-label="Menu de administração">
            <Link class="navbar-brand fw-bold fs-3 d-flex align-items-center gap-2" href="/">
                <img :src="logoPatudo" alt="Patudo" width="70" height="70" />
                <span>Patudo</span>
            </Link>

            <div class="navbar-section-title">Administração</div>

            <nav class="navbar-nav">
                <Link
                    v-for="item in navigation"
                    :key="item.href"
                    :href="item.href"
                    class="navbar-link"
                    :class="{ active: isActive(item.href) }"
                    :aria-current="isActive(item.href) ? 'page' : undefined"
                >
                    <span>{{ item.label }}</span>
                    <span v-if="badgeCount(item.badge) > 0" class="navbar-badge">{{ badgeCount(item.badge) }}</span>
                </Link>
            </nav>

            <div class="navbar-footer">
                <button type="button" class="navbar-link logout w-100 border-0 bg-transparent text-start" @click="router.post('/logout')">
                    Terminar sessão
                </button>
            </div>
        </aside>

        <main class="admin-main patudo-content">
            <header class="main-header">
                <h1>Utilizadores</h1>
                <div class="admin-chip">
                    <span>{{ adminName }}</span>
                    <img
                        v-if="adminAvatar"
                        :src="adminAvatar"
                        :alt="adminName"
                        class="admin-avatar"
                    />
                    <span v-else class="admin-avatar" aria-hidden="true"></span>
                </div>
            </header>

            <section class="toolbar" aria-label="Pesquisa e filtros">
                <label class="search-field">
                    <Search :size="18" />
                    <input v-model="filters.search" type="search" placeholder="Pesquisar por nome ou email" />
                    <button v-if="filters.search" type="button" class="icon-button" aria-label="Limpar pesquisa" @click="filters.search = ''"><X :size="15" /></button>
                </label>

                <div class="filters">
                    <button
                        v-for="f in typeFilters"
                        :key="f.label"
                        type="button"
                        class="filter-pill"
                        :class="{ selected: filters.type === f.value }"
                        :aria-pressed="filters.type === f.value"
                        @click="filters.type = f.value"
                    >{{ f.label }}</button>

                    <label class="filter-pill filter-select">
                        <select v-model="filters.status" aria-label="Filtrar por estado">
                            <option value="">Estado: Todos</option>
                            <option value="active">Estado: Ativo</option>
                            <option value="suspended">Estado: Suspenso</option>
                            <option value="banned">Estado: Banido</option>
                        </select>
                        <ChevronDown :size="16" />
                    </label>
                </div>
            </section>

            <section class="users-panel" aria-label="Lista de utilizadores">
                <div class="table-scroll">
                    <table>
                        <thead>
                        <tr>
                            <th>Utilizador</th>
                            <th>Tipo</th>
                            <th>Localização</th>
                            <th>Registo</th>
                            <th>Estado</th>
                            <th class="th-actions">Ações</th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr v-if="tableMessage" class="state-row">
                            <td colspan="6" class="table-state" :class="{ 'state-error': loadError }">
                                {{ tableMessage }}
                                <button v-if="loadError" type="button" class="text-button" @click="loadUsers">Tentar novamente</button>
                            </td>
                        </tr>
                        <template v-else>
                            <tr v-for="u in users" :key="u.id" class="user-row">
                                <td>
                                    <div class="user-cell">
                                        <img :src="u.avatar_url" :alt="`Foto de perfil de ${u.name}`" class="avatar" loading="lazy" />
                                        <span class="user-copy">
                                            <strong>{{ u.name }}</strong>
                                            <small>{{ u.email }}</small>
                                        </span>
                                    </div>
                                </td>
                                <td><span class="type-pill" :class="`type-${u.type}`">{{ typeLabel[u.type] }}</span></td>
                                <td>{{ u.location || '—' }}</td>
                                <td>{{ formatDate(u.created_at, shortDate) }}</td>
                                <td>
                                    <span class="status-pill" :class="[`status-${u.account_status}`, { danger: u.account_status === 'suspended' }]">
                                        <component :is="statusIcon[u.account_status]" :size="14" :stroke-width="2.5" />
                                        {{ statusLabel[u.account_status] }}
                                    </span>
                                </td>
                                <td class="actions-cell">
                                    <div class="row-actions">
                                        <Link :href="userDetailHref(u.id)" class="view-button">Ver</Link>
                                    </div>
                                </td>
                            </tr>
                        </template>
                        </tbody>
                    </table>
                </div>
            </section>

            <footer class="pagination">
                <span>{{ rangeLabel }}</span>
                <div class="page-controls" aria-label="Paginação">
                    <button type="button" aria-label="Página anterior" :disabled="meta.current_page <= 1 || loading" @click="goTo(meta.current_page - 1)"><ChevronLeft :size="18" /></button>
                    <button
                        v-for="n in pageNumbers"
                        :key="n"
                        type="button"
                        :class="{ current: n === meta.current_page }"
                        :aria-current="n === meta.current_page ? 'page' : undefined"
                        @click="goTo(n)"
                    >{{ n }}</button>
                    <button v-if="lastShown < meta.last_page" type="button" aria-label="Mais páginas" @click="goTo(lastShown + 1)">…</button>
                    <button type="button" aria-label="Página seguinte" :disabled="meta.current_page >= meta.last_page || loading" @click="goTo(meta.current_page + 1)"><ChevronRight :size="18" /></button>
                </div>
            </footer>
        </main>
    </div>
</template>

<style scoped>
.admin-shell {
    --line: #e9b99a;
    --line-soft: #f1d3bd;
    --avatar-bg: #f9d7ae;
    display: flex;
    flex-direction: row;
    overflow: visible;
    min-height: 100vh;
    color: var(--patudo-castanhoDark, #2e1d14);
    font-family: inherit;
}

/* Sidebar */
.admin-sidebar {
    position: sticky;
    top: 0;
    width: 214px;
    height: 100vh;
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    padding: 17px 15px 24px;
    background: #fffaf3;
    border-right: 1.5px solid var(--line);
}

.brand {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0 3px;
    color: inherit;
    font-size: 1.445rem;
    font-weight: 600;
    text-decoration: none;
}

.menu-label {
    margin: 22px 12px 14px;
    color: var(--patudo-castanhoMid, #7a6657);
    font-size: 0.637rem;
    font-weight: 500;
    letter-spacing: 0.02em;
}

.menu {
    display: grid;
    gap: 5px;
}

.menu-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    min-height: 39px;
    padding: 0 10px 0 19px;
    border-radius: 849px;
    color: var(--patudo-castanhoDark, #2e1d14);
    font-size: 0.807rem;
    font-weight: 600;
    text-decoration: none;
    transition: background 0.15s ease;
}

.menu-item:hover {
    background: rgb(254 215 170 / 45%);
}

.menu-badge {
    display: inline-flex;
    min-width: 27px;
    height: 20px;
    align-items: center;
    justify-content: center;
    border-radius: 849px;
    background: var(--patudo-terracota, #c2410c);
    color: #fff;
    font-size: 0.637rem;
    font-weight: 700;
}

.menu-item.active {
    background: var(--patudo-castanhoDark, #2e1d14);
    color: #fff;
}

/* Cabeçalho e filtros */
.admin-main {
    flex: 1;
    min-width: 0;
    padding: 34px clamp(17px, 3vw, 34px) 27px;
}

.main-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 17px;
    margin-bottom: 29px;
}

.main-header h1 {
    margin: 10px 0 0;
    font-size: clamp(1.53rem, 2.6vw, 1.912rem);
    font-weight: 700;
    line-height: 1.1;
}

.admin-chip {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 0.807rem;
    font-weight: 700;
}

.admin-avatar {
    width: 39px;
    height: 39px;
    border: 1.5px solid var(--patudo-castanhoDark, #2e1d14);
    border-radius: 50%;
    background: var(--avatar-bg);
    object-fit: cover;
}

.toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 14px;
    margin-bottom: 20px;
}

.search-field, .filter-pill {
    height: 39px;
    border: 2px solid var(--patudo-terracota, #c2410c);
    border-radius: 849px;
    background: var(--patudo-branco, #fffaf3);
    color: var(--patudo-castanhoDark, #2e1d14);
}

.search-field {
    display: flex;
    flex: 1 1 238px;
    max-width: 314px;
    align-items: center;
    gap: 10px;
    padding: 0 17px;
}

.search-field input {
    width: 100%;
    border: 0;
    outline: 0;
    background: transparent;
    color: inherit;
    font-size: 0.807rem;
}

.search-field input::placeholder {
    color: var(--patudo-castanhoMid, #7a6657);
    opacity: 0.8;
}

.search-field input::-webkit-search-cancel-button {
    display: none;
}

.search-field:focus-within, .filter-pill:focus-visible, .filter-select:focus-within {
    box-shadow: 0 0 0 3px rgb(194 65 12 / 22%);
}

.icon-button {
    display: inline-flex;
    width: 31px;
    height: 31px;
    align-items: center;
    justify-content: center;
    border: 0;
    border-radius: 50%;
    background: transparent;
    color: var(--patudo-castanhoMid, #7a6657);
    cursor: pointer;
}

.icon-button:hover {
    background: rgb(254 215 170 / 55%);
}

.filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

.filter-pill {
    display: inline-flex;
    align-items: center;
    padding: 0 19px;
    font-size: 0.765rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease;
}

.filter-pill:hover:not(.selected) {
    background: rgb(254 215 170 / 45%);
}

.filter-pill.selected {
    background: var(--patudo-terracota, #c2410c);
    color: #fff;
}

.filter-select {
    position: relative;
    min-width: 170px;
    padding: 0;
}

.filter-select select {
    width: 100%;
    height: 100%;
    padding: 0 44px 0 19px;
    border: 0;
    border-radius: 849px;
    outline: 0;
    background: transparent;
    color: inherit;
    font: inherit;
    font-weight: 600;
    appearance: none;
    cursor: pointer;
}

.filter-select svg {
    position: absolute;
    right: 15px;
    pointer-events: none;
}

/* Tabela */
.users-panel {
    padding: 10px 10px 3px;
    border: 2px solid var(--patudo-terracota, #c2410c);
    border-radius: 22px;
    background: #fffaf3;
}

.table-scroll {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 731px;
    border-collapse: separate;
    border-spacing: 0 8px;
    text-align: left;
}

th {
    padding: 8px 14px 3px;
    color: var(--patudo-castanhoMid, #7a6657);
    font-size: 0.612rem;
    font-weight: 600;
    letter-spacing: 0.03em;
    text-transform: uppercase;
    white-space: nowrap;
}

th:first-child {
    padding-left: 31px;
}

.th-actions {
    text-align: right;
    padding-right: 17px;
}

.user-row td {
    padding: 7px 14px;
    border-top: 1.5px solid var(--line-soft);
    border-bottom: 1.5px solid var(--line-soft);
    background: var(--patudo-branco, #fffaf3);
    color: var(--patudo-castanhoDark, #2e1d14);
    font-size: 0.748rem;
    white-space: nowrap;
}

.user-row td:first-child {
    padding-left: 14px;
    border-left: 1.5px solid var(--line-soft);
    border-radius: 12px 0 0 12px;
}

.user-row td:last-child {
    border-right: 1.5px solid var(--line-soft);
    border-radius: 0 12px 12px 0;
}

.user-row:hover td {
    background: #fff4e8;
}

.user-cell {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 187px;
}

.avatar {
    display: block;
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    border: 1.5px solid var(--line);
    border-radius: 50%;
    background: var(--avatar-bg);
    object-fit: cover;
}

.user-copy {
    display: grid;
    gap: 2px;
}

.user-copy strong {
    font-size: 0.765rem;
    font-weight: 600;
}

.user-copy small {
    color: var(--patudo-castanhoMid, #7a6657);
    font-size: 0.629rem;
}

.type-pill, .status-pill {
    display: inline-flex;
    height: 27px;
    align-items: center;
    justify-content: center;
    gap: 5px;
    border: 2px solid transparent;
    border-radius: 849px;
    font-size: 0.68rem;
    font-weight: 600;
}

.type-pill {
    min-width: 82px;
    padding: 0 12px;
}

.type-owner {
    border-color: var(--patudo-terracota, #c2410c);
    background: var(--patudo-terracota, #c2410c);
    color: #fff;
}

.type-petsitter {
    border-color: var(--patudo-terracota, #c2410c);
    background: #fffaf3;
    color: var(--patudo-terracota, #c2410c);
}

.type-admin {
    background: var(--patudo-castanhoDark, #2e1d14);
    border-color: var(--patudo-castanhoDark, #2e1d14);
    color: #fff;
}

.status-pill {
    min-width: 105px;
    padding: 0 12px;
}

.status-active {
    background: var(--patudo-verde, #4f6f52);
    border-color: var(--patudo-verde, #4f6f52);
    color: #fff;
}

.status-pending {
    background: var(--patudo-branco, #fffaf3);
    border-color: var(--line);
    color: var(--patudo-castanhoDark, #2e1d14);
}

.status-pill.danger {
    background: #dc3545;
    border-color: #dc3545;
    color: #fff;
}

.status-banned {
    background: #9e3d3d;
    border-color: #9e3d3d;
    color: #fff;
}

.actions-cell {
    text-align: right;
}

.row-actions {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.view-button {
    display: inline-flex;
    min-width: 53px;
    height: 31px;
    align-items: center;
    justify-content: center;
    padding: 0 12px;
    border: 2px solid var(--patudo-terracota, #c2410c);
    border-radius: 849px;
    background: var(--patudo-terracota, #c2410c);
    color: #fff;
    font-size: 0.697rem;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: background 0.15s ease, border-color 0.15s ease;
}

.view-button:hover {
    border-color: var(--patudo-laranjaVivo, #f97316);
    background: var(--patudo-laranjaVivo, #f97316);
}

.state-row td {
    border: 0;
}

.table-state {
    height: 128px;
    color: var(--patudo-castanhoMid, #7a6657);
    text-align: center;
    white-space: normal;
}

.state-error {
    color: #b4372c;
}

.text-button {
    border: 0;
    background: transparent;
    color: var(--patudo-terracota, #c2410c);
    font-size: 0.722rem;
    font-weight: 700;
    cursor: pointer;
}

.text-button:hover {
    text-decoration: underline;
}

/* Paginação */
.pagination {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    padding: 17px 20px 0 0;
}

.pagination > span {
    color: var(--patudo-castanhoMid, #7a6657);
    font-size: 0.697rem;
}

.page-controls {
    display: flex;
    align-items: center;
    gap: 7px;
}

.page-controls button {
    display: inline-flex;
    width: 34px;
    height: 34px;
    align-items: center;
    justify-content: center;
    border: 2px solid var(--patudo-terracota, #c2410c);
    border-radius: 10px;
    background: var(--patudo-branco, #fffaf3);
    color: var(--patudo-castanhoDark, #2e1d14);
    font-size: 0.748rem;
    font-weight: 700;
    cursor: pointer;
}

.page-controls button:hover:not(:disabled):not(.current) {
    background: rgb(254 215 170 / 55%);
}

.page-controls button.current {
    background: var(--patudo-terracota, #c2410c);
    color: #fff;
}

.page-controls button:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}

/* Responsivo */
@media (max-width: 1100px) {
    .admin-sidebar {
        width: 196px;
    }
    .brand {
        font-size: 1.36rem;
    }
    .menu-item {
        padding-left: 17px;
    }
}

@media (max-width: 850px) {
    .admin-sidebar {
        width: 162px;
    }
    .toolbar {
        flex-direction: column;
        align-items: stretch;
    }
    .search-field {
        max-width: none;
    }
    .pagination {
        padding-right: 0;
    }
}

@media (max-width: 620px) {
    .admin-shell {
        display: block;
    }
    .admin-sidebar {
        position: static;
        width: 100%;
        height: auto;
        padding: 10px 14px;
        border-right: 0;
        border-bottom: 1.5px solid var(--line);
    }
    .admin-sidebar > div {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }
    .brand {
        padding: 0;
        font-size: 0.935rem;
    }
    .brand img {
        width: 27px;
        height: 27px;
    }
    .menu-label, .logout, .menu-badge {
        display: none;
    }
    .menu {
        display: flex;
        gap: 3px;
        overflow-x: auto;
    }
    .menu-item {
        min-height: 34px;
        padding: 0 10px;
        font-size: 0.722rem;
        white-space: nowrap;
    }
    .admin-main {
        padding: 20px 12px;
    }
    .main-header {
        margin-bottom: 20px;
    }
    .main-header h1 {
        margin-top: 5px;
    }
    .admin-chip span:first-child {
        display: none;
    }
    .users-panel {
        padding: 8px 7px;
        border-radius: 19px;
    }
    .pagination {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>
