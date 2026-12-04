<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Search, X } from '@lucide/vue';
import { computed, onMounted, ref, watch } from 'vue';
import { getAdminListParams, saveAdminListParams } from '@/composables/useAdminListState';
import logoPatudo from '@/../../assets/logoPatudo.svg';

type BookingStatus =
    | 'pending'
    | 'approved'
    | 'rejected'
    | 'completed'
    | 'cancelled';
type FilterTab =
    | 'Todas'
    | 'Pendentes'
    | 'Aceites'
    | 'Concluídas'
    | 'Canceladas';

interface ApiBooking {
    id: number;
    user_id: number;
    petsitter_id: number;
    service_id: number;
    service: { id: number; name: string; price: number } | null;
    owner: {
        id: number;
        name: string;
        location?: string | null;
        avatar_url?: string | null;
    } | null;
    petsitter: {
        id: number;
        name: string;
        location?: string | null;
        avatar_url?: string | null;
    } | null;
    start_date: string;
    end_date: string;
    status: BookingStatus;
    total_price: number;
    animals: {
        id: number;
        name: string;
        species: string;
        breed?: string | null;
        age?: number | null;
        photo?: string | null;
    }[];
    review: {
        id: number;
        rating: number;
        comment: string;
        created_at: string;
    } | null;
    created_at: string;
    message?: string | null;
    zone?: string | null;
    entrance_hour?: string | null;
    exit_hour?: string | null;
}

interface AdminBooking {
    id: number;
    ownerName: string;
    petName: string;
    sitterName: string;
    location: string;
    service: string;
    period: string;
    total: number;
    status: BookingStatus;
    ownerAvatar?: string | null;
    sitterAvatar?: string | null;
}

interface AdminNavItem {
    label: string;
    href: string;
    badge?: number;
    active?: boolean;
}

interface AdminCountsProps {
    pending_petsitters?: number;
    open_reports?: number;
    open_support?: number;
}

interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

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

function parseDate(iso?: string): Date | null {
    if (!iso) return null;
    let date: Date;
    if (iso.includes('T')) {
        date = new Date(iso);
    } else if (iso.match(/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/)) {
        date = new Date(iso.replace(' ', 'T') + 'Z');
    } else if (iso.match(/^\d{4}-\d{2}-\d{2}$/)) {
        date = new Date(iso + 'T00:00:00Z');
    } else {
        date = new Date(iso);
    }
    return isNaN(date.getTime()) ? null : date;
}

const inertiaPage = usePage();
const listParams = getAdminListParams('/admin/bookings', inertiaPage.url);
const filterByStatus: Partial<Record<BookingStatus, FilterTab>> = {
    pending: 'Pendentes',
    approved: 'Aceites',
    completed: 'Concluídas',
    cancelled: 'Canceladas',
};
const initialStatus = listParams.get('status') as BookingStatus | null;
const initialPage = Number.parseInt(listParams.get('page') ?? '1', 10);
const searchQuery = ref(listParams.get('search') ?? '');
const selectedFilter = ref<FilterTab>(
    Object.entries(filterByStatus).find(([status]) => status === initialStatus)?.[1] ?? 'Todas',
);
const currentPage = ref(Number.isFinite(initialPage) && initialPage > 0 ? initialPage : 1);
const pageSize = 8;
const meta = ref<PaginationMeta>({ current_page: 1, last_page: 1, per_page: pageSize, total: 0, from: null, to: null });
const loading = ref(false);

const adminCounts = computed(
    () => (inertiaPage.props as { adminCounts?: AdminCountsProps }).adminCounts,
);

const adminUser = computed(() => inertiaPage.props.auth?.user ?? null);
const adminName = computed(() => adminUser.value?.name ?? 'Administrador');
const adminAvatar = computed(
    () => adminUser.value?.avatar || adminUser.value?.avatar_url || null,
);

const navItems = computed<AdminNavItem[]>(() => [
    { label: 'Utilizadores', href: '/admin/users' },
    {
        label: 'Verificações',
        href: '/admin/petsitters/pending',
        badge: adminCounts.value?.pending_petsitters,
    },
    { label: 'Reservas', href: '/admin/bookings', active: true },
    { label: 'Avaliações', href: '/admin/reviews' },
    {
        label: 'Denúncias',
        href: '/admin/reports',
        badge: adminCounts.value?.open_reports,
    },
    {
        label: 'Suporte',
        href: '/admin/support',
        badge: adminCounts.value?.open_support,
    },
    { label: 'Definições', href: '/admin/settings' },
]);

const filterTabs: FilterTab[] = [
    'Todas',
    'Pendentes',
    'Aceites',
    'Concluídas',
    'Canceladas',
];

const bookings = ref<AdminBooking[]>([]);

const mapApiToAdmin = (api: ApiBooking): AdminBooking => {
    const start = parseDate(api.start_date);
    const end = parseDate(api.end_date);
    const period =
        start && end
            ? `${start.toLocaleDateString('pt-PT', { day: '2-digit', month: '2-digit' })} – ${end.toLocaleDateString('pt-PT', { day: '2-digit', month: '2-digit' })}`
            : '—';
    const petNames = api.animals.map((a) => a.name).join(', ') || '—';

    return {
        id: api.id,
        ownerName: api.owner?.name ?? '—',
        petName: petNames,
        sitterName: api.petsitter?.name ?? '—',
        location: api.petsitter?.location ?? api.owner?.location ?? '—',
        service: api.service?.name ?? '—',
        period,
        total: api.total_price,
        status: api.status,
        ownerAvatar: api.owner?.avatar_url ?? null,
        sitterAvatar: api.petsitter?.avatar_url ?? null,
    };
};

// estado que cada aba pede à API do admin (null = todas)
const statusByFilter: Record<FilterTab, BookingStatus | null> = {
    Todas: null,
    Pendentes: 'pending',
    Aceites: 'approved',
    Concluídas: 'completed',
    Canceladas: 'cancelled',
};

function filterParams(pageNumber = currentPage.value) {
    const params = new URLSearchParams();
    const status = statusByFilter[selectedFilter.value];
    if (status) params.set('status', status);
    if (searchQuery.value.trim()) params.set('search', searchQuery.value.trim());
    if (pageNumber > 1) params.set('page', String(pageNumber));
    return params;
}

function persistFilters(pageNumber = currentPage.value) {
    saveAdminListParams('/admin/bookings', filterParams(pageNumber));
}

// GET /api/admin/bookings: todas as reservas (não só as do admin), com filtro, pesquisa e paginação no servidor
const loadBookings = async () => {
    loading.value = true;
    persistFilters();
    try {
        const params = new URLSearchParams();
        params.set('page', String(currentPage.value));
        params.set('per_page', String(pageSize));

        const status = statusByFilter[selectedFilter.value];
        if (status) {
            params.set('status', status);
        }

        const search = searchQuery.value.trim();
        if (search) {
            params.set('search', search);
        }

        const res = await apiFetch(`/api/admin/bookings?${params.toString()}`);
        const text = await res.text();

        if (!res.ok) throw new Error(`HTTP ${res.status}`);

        const data = JSON.parse(text);
        const items = data.data ?? data;

        bookings.value = items.map(mapApiToAdmin);

        const apiMeta = data.meta;
        const total = apiMeta?.total ?? data.total ?? items.length;
        meta.value = {
            current_page: apiMeta?.current_page ?? currentPage.value,
            last_page: apiMeta?.last_page ?? Math.max(1, Math.ceil(total / pageSize)),
            per_page: apiMeta?.per_page ?? pageSize,
            total,
            from: apiMeta?.from ?? (total ? (currentPage.value - 1) * pageSize + 1 : null),
            to: apiMeta?.to ?? (total ? Math.min(currentPage.value * pageSize, total) : null),
        };
    } catch (e) {
        console.error('[BookingsView] loadBookings error:', e);
        bookings.value = [];
        meta.value = { current_page: 1, last_page: 1, per_page: pageSize, total: 0, from: null, to: null };
    } finally {
        loading.value = false;
    }
};

function goTo(target: number) {
    if (target < 1 || target > meta.value.last_page || target === currentPage.value) return;
    currentPage.value = target;
}

const rangeLabel = computed(() => {
    if (meta.value.total === 0) return '0 reservas';
    const total = new Intl.NumberFormat('pt-PT').format(meta.value.total);
    return `A mostrar ${meta.value.from ?? 1}–${meta.value.to ?? meta.value.total} de ${total}`;
});

const pageNumbers = computed(() => {
    const first = Math.max(1, meta.value.current_page - 2);
    const last = Math.min(meta.value.last_page, first + 2);
    return Array.from({ length: Math.max(0, last - first + 1) }, (_, i) => first + i);
});
const lastShown = computed(() => pageNumbers.value[pageNumbers.value.length - 1] ?? 1);

watch(
    [currentPage, selectedFilter],
    () => {
        persistFilters();
        void loadBookings();
    },
    { deep: true },
);

// a pesquisa vai ao servidor (procura em todas as reservas), à espera que se pare de escrever
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(searchQuery, () => {
    clearTimeout(searchTimer);
    persistFilters(1);
    searchTimer = setTimeout(() => {
        if (currentPage.value !== 1) {
            currentPage.value = 1; // o watch acima recarrega
        } else {
            void loadBookings();
        }
    }, 300);
});

onMounted(() => {
    persistFilters();
    void loadBookings();
});

function setFilter(tab: FilterTab) {
    selectedFilter.value = tab;
    currentPage.value = 1;
}

function viewBooking(id: number) {
    const query = filterParams().toString();
    router.visit(`/admin/bookings/${id}${query ? `?${query}` : ''}`);
}

function logout() {
    router.post('/logout');
}

function statusBadgeClass(status: BookingStatus) {
    switch (status) {
        case 'approved':
        case 'completed':
            return 'status-pill--success';
        case 'pending':
            return 'status-pill--pending';
        case 'rejected':
        case 'cancelled':
            return 'status-pill--cancelled';
    }
}

const statusLabels: Record<BookingStatus, string> = {
    pending: 'Pendente',
    approved: 'Aceite',
    rejected: 'Recusada',
    completed: 'Concluída',
    cancelled: 'Cancelada',
};

const filteredBookings = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return bookings.value.filter((item) => {
        const matchesSearch =
            !q ||
            String(item.id).includes(q) ||
            item.ownerName.toLowerCase().includes(q) ||
            item.sitterName.toLowerCase().includes(q) ||
            item.petName.toLowerCase().includes(q) ||
            item.location.toLowerCase().includes(q);

        return matchesSearch;
    });
});

const paginatedBookings = computed(() => filteredBookings.value);
</script>

<template>
    <Head title="Reservas — Administração" />

    <div class="patudo-page-shell patudo-admin-shell">
        <aside class="patudo-navbar" aria-label="Menu de administração">
            <Link
                class="navbar-brand fw-bold fs-3 d-flex align-items-center gap-2"
                href="/"
            >
                <img :src="logoPatudo" alt="Patudo" width="70" height="70" />
                <span>Patudo</span>
            </Link>

            <div class="navbar-section-title">Administração</div>

            <nav class="navbar-nav">
                <Link
                    v-for="item in navItems"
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
                <button
                    type="button"
                    class="navbar-link logout w-100 border-0 bg-transparent text-start"
                    @click="logout"
                >
                    Terminar sessão
                </button>
            </div>
        </aside>

        <main class="admin-main patudo-content">
            <header class="main-header">
                <h1>Reservas</h1>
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
                    <input
                        v-model="searchQuery"
                        type="search"
                        placeholder="Pesquisar dono, cuidador ou nº"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        class="icon-button"
                        aria-label="Limpar pesquisa"
                        @click="searchQuery = ''"
                    >
                        <X :size="15" />
                    </button>
                </label>

                <div class="filters">
                    <button
                        v-for="tab in filterTabs"
                        :key="tab"
                        type="button"
                        class="filter-pill"
                        :class="{ selected: selectedFilter === tab }"
                        :aria-pressed="selectedFilter === tab"
                        @click="setFilter(tab)"
                    >
                        {{ tab }}
                    </button>
                </div>
            </section>

            <section class="admin-panel" aria-label="Lista de reservas">
                <div class="table-scroll">
                    <table class="admin-table">
                        <thead>
                        <tr>
                            <th>Nº</th>
                            <th>Dono</th>
                            <th>Cuidador</th>
                            <th>Serviço</th>
                            <th>Período</th>
                            <th>Total</th>
                            <th>Estado</th>
                            <th class="th-actions">Ações</th>
                        </tr>
                        </thead>
                        <tbody>
                        <tr
                            v-for="booking in paginatedBookings"
                            :key="booking.id"
                            class="booking-row"
                        >
                            <td class="fw-bold">#{{ booking.id }}</td>
                            <td>
                                <div
                                    class="d-flex align-items-center gap-2"
                                >
                                    <img
                                        v-if="booking.ownerAvatar"
                                        :src="booking.ownerAvatar"
                                        :alt="booking.ownerName"
                                        class="person-avatar"
                                    />
                                    <span
                                        v-else
                                        class="person-avatar"
                                    ></span>
                                    <div>
                                        <div class="fw-semibold">
                                            {{ booking.ownerName }}
                                        </div>
                                        <small class="text-secondary">{{
                                                booking.petName
                                            }}</small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div
                                    class="d-flex align-items-center gap-2"
                                >
                                    <img
                                        v-if="booking.sitterAvatar"
                                        :src="booking.sitterAvatar"
                                        :alt="booking.sitterName"
                                        class="person-avatar"
                                    />
                                    <span
                                        v-else
                                        class="person-avatar"
                                    ></span>
                                    <div>
                                        <div class="fw-semibold">
                                            {{ booking.sitterName }}
                                        </div>
                                        <small class="text-secondary">{{
                                                booking.location
                                            }}</small>
                                    </div>
                                </div>
                            </td>
                            <td>{{ booking.service }}</td>
                            <td>{{ booking.period }}</td>
                            <td class="fw-bold">{{ booking.total }} €</td>
                            <td>
                                    <span
                                        class="status-pill"
                                        :class="
                                            statusBadgeClass(booking.status)
                                        "
                                    >
                                        <svg
                                            v-if="
                                                booking.status === 'approved' ||
                                                booking.status === 'completed'
                                            "
                                            width="13"
                                            height="13"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2.5"
                                            class="me-1"
                                            aria-hidden="true"
                                        >
                                            <polyline points="20 6 9 17 4 12" />
                                        </svg>
                                        <svg
                                            v-else-if="
                                                booking.status === 'pending'
                                            "
                                            width="13"
                                            height="13"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2.2"
                                            class="me-1"
                                            aria-hidden="true"
                                        >
                                            <circle cx="12" cy="12" r="9" />
                                            <polyline
                                                points="12 7 12 12 15.5 14"
                                            />
                                        </svg>
                                        <svg
                                            v-else
                                            width="13"
                                            height="13"
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="2.5"
                                            class="me-1"
                                            aria-hidden="true"
                                        >
                                            <line
                                                x1="18"
                                                y1="6"
                                                x2="6"
                                                y2="18"
                                            />
                                            <line
                                                x1="6"
                                                y1="6"
                                                x2="18"
                                                y2="18"
                                            />
                                        </svg>
                                        {{ statusLabels[booking.status] }}
                                    </span>
                            </td>
                            <td class="actions-cell">
                                <div class="row-actions">
                                    <button
                                        type="button"
                                        class="view-button"
                                        @click="viewBooking(booking.id)"
                                    >
                                        Ver
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="paginatedBookings.length === 0" class="state-row">
                            <td
                                colspan="8"
                                class="table-state"
                            >
                                Nenhuma reserva encontrada com os filtros
                                atuais.
                            </td>
                        </tr>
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
.brand-icon,
.brand-text {
    color: var(--patudo-laranjaVivo);
}

.search-field {
    display: flex;
    flex: 1 1 238px;
    max-width: 314px;
    align-items: center;
    gap: 10px;
    height: 39px;
    padding: 0 17px;
    border: 2px solid var(--patudo-terracota, #c2410c);
    border-radius: 849px;
    background: var(--patudo-branco, #fffaf3);
    color: var(--patudo-castanhoDark, #2e1d14);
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

.search-field:focus-within {
    box-shadow: 0 0 0 3px rgb(194 65 12 / 22%);
}

.toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 14px;
    margin-bottom: 20px;
}

.filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}

.filter-pill {
    display: inline-flex;
    height: 39px;
    align-items: center;
    padding: 0 19px;
    border: 2px solid var(--patudo-terracota, #c2410c);
    border-radius: 849px;
    background: var(--patudo-branco, #fffaf3);
    color: var(--patudo-castanhoDark, #2e1d14);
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
    cursor: pointer;
    transition: background 0.15s ease, border-color 0.15s ease;
}

.view-button:hover {
    border-color: var(--patudo-laranjaVivo, #f97316);
    background: var(--patudo-laranjaVivo, #f97316);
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

.person-avatar {
    border-radius: 50%;
    background-color: var(--avatar-bg, #f9d7ae);
    border: 1.5px solid var(--line, #e9b99a);
    flex-shrink: 0;
}

.person-avatar {
    width: 34px;
    height: 34px;
}

.status-pill {
    display: inline-flex;
    height: 27px;
    min-width: 105px;
    align-items: center;
    justify-content: center;
    gap: 5px;
    padding: 0 12px;
    border: 2px solid transparent;
    border-radius: 849px;
    font-size: 0.68rem;
    font-weight: 600;
    white-space: nowrap;
}

.status-pill--success {
    background: var(--patudo-verde, #4f6f52);
    border-color: var(--patudo-verde, #4f6f52);
    color: #fff;
}

.status-pill--pending {
    background: var(--patudo-branco, #fffaf3);
    border-color: var(--line, #e9b99a);
    color: var(--patudo-castanhoDark, #2e1d14);
}

.status-pill--cancelled {
    background: #a64b43;
    border-color: #a64b43;
    color: #fff;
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

@media (max-width: 620px) {
    .pagination {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>
