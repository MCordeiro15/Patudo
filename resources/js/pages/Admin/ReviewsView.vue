<!-- Página do administrador para moderar avaliações: lista com filtros, pesquisa, paginação, publicar e remover. -->
<!-- Admin page to moderate reviews: list with filters, search, pagination, publish and remove. -->
<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Check, ChevronLeft, ChevronRight, Flag, Search, X } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { getAdminListParams, saveAdminListParams } from '@/composables/useAdminListState';
import logoPatudo from '../../../../assets/logoPatudo.svg';

type ReviewStatus = 'published' | 'flagged' | 'removed';
type StatusFilter = 'all' | ReviewStatus;

interface AdminReview {
    id: number;
    star_rating: number;
    comment: string | null;
    status: ReviewStatus;
    author: { id: number; name: string } | null;
    petsitter: { id: number; name: string } | null;
    created_at: string;
}

type Counts = Record<StatusFilter, number>;

interface PageMeta {
    from: number | null;
    to: number | null;
    total: number;
    last_page: number;
    counts: Counts;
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

// ---------- Sidebar ----------
const inertiaPage = usePage();

const menu = computed(() => [
    { label: 'Utilizadores', href: '/admin/users' },
    { label: 'Verificações', href: '/admin/petsitters/pending', badge: inertiaPage.props.adminCounts?.pending_petsitters },
    { label: 'Reservas', href: '/admin/bookings' },
    { label: 'Avaliações', href: '/admin/reviews', active: true },
    { label: 'Denúncias', href: '/admin/reports', badge: inertiaPage.props.adminCounts?.open_reports },
    { label: 'Suporte', href: '/admin/support', badge: inertiaPage.props.adminCounts?.open_support },
    { label: 'Definições', href: '/admin/settings' },
]);

const adminUser = computed(() => inertiaPage.props.auth?.user ?? null);
const adminName = computed(() => adminUser.value?.name ?? 'Administrador');
const adminAvatar = computed(
    () => adminUser.value?.avatar || adminUser.value?.avatar_url || null,
);

const logout = () => {
    router.post('/logout');
};

// ---------- Estado da página ----------
const statusLabels: Record<ReviewStatus, string> = {
    published: 'Publicada',
    flagged: 'Sinalizada',
    removed: 'Removida',
};

const reviews = ref<AdminReview[]>([]);
const counts = ref<Counts>({ all: 0, published: 0, flagged: 0, removed: 0 });
const meta = ref({ from: 0, to: 0, total: 0 });
const listParams = getAdminListParams('/admin/reviews', inertiaPage.url);
const initialStatus = listParams.get('status');
const initialPage = Number.parseInt(listParams.get('page') ?? '1', 10);
const status = ref<StatusFilter>(['all', 'published', 'flagged', 'removed'].includes(initialStatus ?? '') ? (initialStatus as StatusFilter) : 'all');
const search = ref(listParams.get('search') ?? '');
const page = ref(Number.isFinite(initialPage) && initialPage > 0 ? initialPage : 1);
const lastPage = ref(1);
const loading = ref(false);
const error = ref('');
const busyId = ref<number | null>(null);
const expandedId = ref<number | null>(null);

// só a resposta do último pedido é usada (evita resultados antigos a sobrepor-se)
let requestId = 0;

const tabs = computed<{ key: StatusFilter; label: string }[]>(() => [
    { key: 'all', label: 'Todas' },
    { key: 'flagged', label: `Sinalizadas (${counts.value.flagged})` },
    { key: 'published', label: 'Publicadas' },
    { key: 'removed', label: 'Removidas' },
]);

function persistFilters(pageNumber = page.value) {
    const params = new URLSearchParams({ status: status.value });
    if (search.value.trim()) params.set('search', search.value.trim());
    if (pageNumber > 1) params.set('page', String(pageNumber));
    saveAdminListParams('/admin/reviews', params);
}

// GET /api/admin/reviews (filtro por estado, pesquisa e página)
const loadReviews = async () => {
    persistFilters();
    const current = ++requestId;
    loading.value = true;
    error.value = '';

    const params = new URLSearchParams({ status: status.value, page: String(page.value) });
    if (search.value.trim()) params.set('search', search.value.trim());

    try {
        const res = await apiFetch(`/api/admin/reviews?${params}`);
        if (!res.ok) throw new Error(`Erro ${res.status}`);
        const json: { data: AdminReview[]; meta: PageMeta } = await res.json();
        if (current !== requestId) return;

        // ficou sem itens nesta página (ex.: removeu a última): volta à última que existe
        if (!json.data.length && page.value > 1 && page.value > json.meta.last_page) {
            page.value = Math.max(1, json.meta.last_page);
            return loadReviews();
        }

        reviews.value = json.data;
        counts.value = json.meta.counts;
        lastPage.value = json.meta.last_page;
        meta.value = { from: json.meta.from ?? 0, to: json.meta.to ?? 0, total: json.meta.total };
        expandedId.value = null;
    } catch (e) {
        if (current !== requestId) return;
        error.value = `Não foi possível carregar as avaliações (${(e as Error).message}).`;
    } finally {
        if (current === requestId) loading.value = false;
    }
};

const setFilter = (value: StatusFilter) => {
    if (status.value === value) return;
    status.value = value;
    page.value = 1;
    void loadReviews();
};

// pesquisa enquanto escreve, com um pequeno atraso
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(search, () => {
    clearTimeout(searchTimer);
    persistFilters(1);
    searchTimer = setTimeout(() => {
        page.value = 1;
        void loadReviews();
    }, 350);
});

const goToPage = (value: number) => {
    if (value < 1 || value > lastPage.value || value === page.value) return;
    page.value = value;
    void loadReviews();
};

// POST /api/admin/reviews/{id}/publish|remove; depois recarrega a lista e os contadores
const moderate = async (review: AdminReview, action: 'publish' | 'remove') => {
    busyId.value = review.id;
    error.value = '';
    try {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
        const res = await apiFetch(`/api/admin/reviews/${review.id}/${action}`, { method: 'POST' });
        if (!res.ok) {
            error.value = `Não foi possível ${action === 'publish' ? 'publicar' : 'remover'} a avaliação (erro ${res.status}).`;
            return;
        }
        await loadReviews();
    } catch {
        error.value = 'Não foi possível contactar o servidor.';
    } finally {
        busyId.value = null;
    }
};

const toggleRow = (id: number) => {
    expandedId.value = expandedId.value === id ? null : id;
};

// ---------- Formatação ----------
const formatRating = (value: number) => Number(value).toFixed(1).replace('.', ',');

const formatDate = (value: string) =>
    new Date(value).toLocaleDateString('pt-PT', { day: '2-digit', month: '2-digit', year: 'numeric' });

const rangeLabel = computed(() => {
    if (meta.value.total === 0) return '0 avaliações';
    const total = new Intl.NumberFormat('pt-PT').format(meta.value.total);
    return `A mostrar ${meta.value.from ?? 1}–${meta.value.to ?? meta.value.total} de ${total}`;
});

const pageNumbers = computed(() => {
    const first = Math.max(1, page.value - 2);
    const last = Math.min(lastPage.value, first + 2);
    return Array.from({ length: Math.max(0, last - first + 1) }, (_, i) => first + i);
});
const lastShown = computed(() => pageNumbers.value[pageNumbers.value.length - 1] ?? 1);

onMounted(() => {
    persistFilters();
    void loadReviews();
});

onBeforeUnmount(() => {
    clearTimeout(searchTimer);
});
</script>

<template>
    <Head title="Avaliações — Administração" />

    <div class="patudo-page-shell patudo-admin-shell">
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

        <main class="admin-main patudo-content">
            <header class="main-header">
                <h1>Avaliações</h1>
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

            <!-- Pesquisa e filtros -->
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <label class="search-field">
                    <Search :size="18" />
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Pesquisar avaliação ou utilizador"
                        aria-label="Pesquisar avaliação ou utilizador"
                    />
                    <button
                        v-if="search"
                        type="button"
                        class="icon-button"
                        aria-label="Limpar pesquisa"
                        @click="search = ''"
                    >
                        <X :size="15" />
                    </button>
                </label>

                <div class="d-flex flex-wrap gap-2" role="group" aria-label="Filtrar por estado">
                    <button
                        v-for="t in tabs"
                        :key="t.key"
                        type="button"
                        class="filter-btn"
                        :class="{ active: status === t.key }"
                        :aria-pressed="status === t.key"
                        @click="setFilter(t.key)"
                    >
                        {{ t.label }}
                    </button>
                </div>
            </div>

            <div v-if="error" class="alert alert-danger py-2 small" role="alert">{{ error }}</div>

            <!-- Tabela -->
            <section class="admin-panel" aria-label="Lista de avaliações">
                <div class="table-scroll">
                    <table class="admin-table">
                        <colgroup>
                            <col style="width: 36%" />
                            <col style="width: 16%" />
                            <col style="width: 16%" />
                            <col style="width: 15%" />
                            <col style="width: 17%" />
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Avaliação</th>
                                <th>Autor</th>
                                <th>Cuidador</th>
                                <th>Data</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="review in reviews" :key="review.id">
                                <tr
                                    class="review-row"
                                    tabindex="0"
                                    :aria-expanded="expandedId === review.id"
                                    @click="toggleRow(review.id)"
                                    @keydown.enter.prevent="toggleRow(review.id)"
                                    @keydown.space.prevent="toggleRow(review.id)"
                                >
                                    <td>
                                        <div class="cell-review">
                                            <span class="rating">★ {{ formatRating(review.star_rating) }}</span>
                                            <span class="comment">{{ review.comment || 'Sem comentário.' }}</span>
                                        </div>
                                    </td>
                                    <td class="fw-bold cell-ellipsis">{{ review.author?.name ?? '—' }}</td>
                                    <td class="cell-ellipsis">{{ review.petsitter?.name ?? '—' }}</td>
                                    <td class="cell-ellipsis">{{ formatDate(review.created_at) }}</td>
                                    <td>
                                        <span class="status-pill" :class="`status-pill--${review.status}`">
                                            <Check v-if="review.status === 'published'" :size="14" :stroke-width="2.5" />
                                            <Flag v-else-if="review.status === 'flagged'" :size="14" fill="currentColor" />
                                            <X v-else :size="14" :stroke-width="2.5" />
                                            {{ statusLabels[review.status] }}
                                        </span>
                                    </td>
                                </tr>

                                <!-- Detalhe (ao clicar na linha): comentário completo e ações de moderação -->
                                <tr v-if="expandedId === review.id" class="review-detail">
                                    <td colspan="5">
                                        <p class="mb-3">{{ review.comment || 'Sem comentário.' }}</p>
                                        <div class="d-flex gap-2">
                                            <button
                                                v-if="review.status !== 'published'"
                                                type="button"
                                                class="btn btn-outline-primary btn-sm"
                                                :disabled="busyId === review.id"
                                                @click="moderate(review, 'publish')"
                                            >
                                                Publicar
                                            </button>
                                            <button
                                                v-if="review.status !== 'removed'"
                                                type="button"
                                                class="btn btn-outline-danger btn-sm rounded-pill"
                                                :disabled="busyId === review.id"
                                                @click="moderate(review, 'remove')"
                                            >
                                                Remover
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </template>

                            <tr v-if="!reviews.length" class="state-row">
                                <td colspan="5" class="table-state">
                                    {{ loading ? 'A carregar...' : 'Nenhuma avaliação encontrada com os filtros atuais.' }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Rodapé: resumo e paginação -->
            <footer class="pagination">
                <span>{{ rangeLabel }}</span>
                <div class="page-controls" aria-label="Paginação">
                    <button type="button" aria-label="Página anterior" :disabled="page <= 1 || loading" @click="goToPage(page - 1)"><ChevronLeft :size="18" /></button>
                    <button
                        v-for="n in pageNumbers"
                        :key="n"
                        type="button"
                        :class="{ current: n === page }"
                        :aria-current="n === page ? 'page' : undefined"
                        @click="goToPage(n)"
                    >{{ n }}</button>
                    <button v-if="lastShown < lastPage" type="button" aria-label="Mais páginas" @click="goToPage(lastShown + 1)">…</button>
                    <button type="button" aria-label="Página seguinte" :disabled="page >= lastPage || loading" @click="goToPage(page + 1)"><ChevronRight :size="18" /></button>
                </div>
            </footer>
        </main>
    </div>
</template>

<style scoped>
/*
    Casca e barra lateral: classes globais do app.css (patudo-page-shell, patudo-admin-shell, patudo-navbar, ...).
*/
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

/*
    Filtros: botões próprios (sem .btn do Bootstrap) para a forma ser sempre a mesma.
    Só mudam a cor de fundo e do texto quando estão selecionados.
*/
.filter-btn {
    height: 34px;
    padding: 0 1.1rem;
    border: 2px solid var(--patudo-terracota);
    border-radius: 999px;
    background-color: #fffaf3;
    color: var(--patudo-castanhoDark);
    font-size: 0.75rem;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
    transition:
        background-color 0.15s ease,
        color 0.15s ease;
}

.filter-btn:hover {
    background-color: rgba(194, 65, 12, 0.08);
}

.filter-btn:focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px rgba(var(--bs-primary-rgb), 0.3);
}

.filter-btn.active,
.filter-btn.active:hover,
.filter-btn.active:focus,
.filter-btn.active:active {
    border-color: var(--patudo-terracota);
    background-color: var(--patudo-terracota);
    color: #ffffff;
}

/* ---------- Tabela ---------- */
.review-row {
    cursor: pointer;
    outline: none;
}

.review-row:focus-visible td {
    border-color: var(--patudo-terracota);
}

.review-detail td {
    padding: 1rem 1.25rem;
    color: var(--patudo-castanhoMid);
    white-space: normal;
}

.review-detail p {
    white-space: pre-wrap;
}

.cell-ellipsis {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.cell-review {
    display: flex;
    align-items: baseline;
    gap: 1.25rem;
    min-width: 0;
}

.rating {
    flex-shrink: 0;
    font-size: 0.9rem;
    font-weight: 700;
}

.comment {
    min-width: 0;
    overflow: hidden;
    color: var(--patudo-castanhoMid);
    font-size: 0.75rem;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* ---------- Estados ---------- */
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

.status-pill--published {
    background: var(--patudo-verde, #4f6f52);
    border-color: var(--patudo-verde, #4f6f52);
    color: #fff;
}

.status-pill--flagged {
    background: var(--patudo-terracota, #c2410c);
    border-color: var(--patudo-terracota, #c2410c);
    color: #fff;
}

.status-pill--removed {
    background: #9e3d3d;
    border-color: #9e3d3d;
    color: #fff;
}

/* ---------- Paginação ---------- */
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

/* ---------- Ecrãs pequenos ---------- */
@media (max-width: 767px) {
    .patudo-admin-shell {
        flex-direction: column;
    }
}
</style>
