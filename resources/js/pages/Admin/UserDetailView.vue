<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Check, ChevronLeft, Clock, SendHorizontal, X } from '@lucide/vue';
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import logoPatudo from '@/../../assets/logoPatudo.svg';

type AccountStatus = 'active' | 'pending' | 'suspended' | 'banned';
type UserType = 'owner' | 'petsitter' | 'admin';
type ModerationAction = 'suspend' | 'ban' | 'warning';
type ReviewStatus = 'published' | 'flagged' | 'removed';

interface Activity {
    type: string;
    id: number;
    description: string;
    created_at: string;
}

interface AdminAnimal {
    id: number;
    name: string;
    species: string;
    breed: string;
    size: string;
    sex: string | null;
    age: number | null;
    weight: string | number | null;
    photo: string | null;
    special_needs: string | null;
}

interface AdminReview {
    id: number;
    star_rating: number;
    comment: string | null;
    status: ReviewStatus;
    author: string | null;
    created_at: string;
}

interface AdminPost {
    id: number;
    title: string | null;
    description: string;
    photos: string[];
    created_at: string;
}

interface AdminPetsitterService {
    id: number;
    type: string;
    price: number;
}

interface AdminUser {
    id: number;
    name: string;
    email: string;
    avatar_url: string;
    phone: string | null;
    location: string | null;
    type: UserType;
    account_status: AccountStatus;
    suspended_until: string | null;
    suspension_reason: string | null;
    created_at: string;
    last_login_at?: string | null;
    services?: AdminPetsitterService[] | null;
    average_rating?: number | null;
    reviews_count?: number;
    reviews: AdminReview[];
    counts?: Record<string, number>;
    animals: AdminAnimal[];
    posts: AdminPost[];
    recent_activity?: Activity[];
}

interface UserNote {
    id: number;
    note: string;
    created_at: string;
    admin?: { id: number; name: string } | null;
}

interface ApiError {
    message?: string;
    errors?: Record<string, string | string[]>;
}

const props = defineProps<{ userId: number }>();
const page = usePage();

const adminUser = computed(() => page.props.auth?.user ?? null);
const adminName = computed(() => adminUser.value?.name ?? 'Administrador');
const adminAvatar = computed(
    () => adminUser.value?.avatar || adminUser.value?.avatar_url || null,
);

const user = ref<AdminUser | null>(null);
const notes = ref<UserNote[]>([]);
const loading = ref(true);
const loadError = ref('');
const noteDraft = ref('');
const noteBusy = ref(false);
const noteError = ref('');
const activeAction = ref<ModerationAction | null>(null);
const actionBusy = ref(false);
const actionError = ref('');
const actionForm = reactive({ duration_days: 7, reason: '', message: '', note: '' });
let requestId = 0;

// `badge` é a chave em `adminCounts` (props partilhadas do Inertia); o número só aparece se for maior que 0.
const navigation: { label: string; href: string; badge?: string }[] = [
    { label: 'Utilizadores', href: '/admin/users' },
    { label: 'Verificações', href: '/admin/petsitters/pending', badge: 'pending_petsitters' },
    { label: 'Reservas', href: '/admin/bookings' },
    { label: 'Avaliações', href: '/admin/reviews' },
    { label: 'Denúncias', href: '/admin/reports', badge: 'open_reports' },
    { label: 'Suporte', href: '/admin/support', badge: 'open_support' },
    { label: 'Definições', href: '/admin/settings' },
];

const typeLabels: Record<UserType, string> = { owner: 'Dono', petsitter: 'Cuidador', admin: 'Administrador' };
const statusLabels: Record<AccountStatus, string> = { active: 'Ativo', pending: 'Pendente', suspended: 'Suspenso', banned: 'Banido' };
const reviewStatusLabels: Record<ReviewStatus, string> = { published: 'Publicada', flagged: 'Sinalizada', removed: 'Removida' };
const statusIcons = { active: Check, pending: Clock, suspended: X, banned: X };
const actionLabels: Record<ModerationAction, string> = { suspend: 'Suspender conta', ban: 'Banir conta', warning: 'Enviar aviso' };
const submitLabels: Record<ModerationAction, string> = { suspend: 'Confirmar suspensão', ban: 'Confirmar banimento', warning: 'Enviar aviso' };

const fields: { key: 'reason' | 'message' | 'note'; label: string; rows: number; max: number; required?: boolean; hide?: ModerationAction }[] = [
    { key: 'reason', label: 'Motivo da ação', rows: 2, max: 2000, required: true, hide: 'warning' },
    { key: 'message', label: 'Mensagem enviada ao utilizador', rows: 3, max: 2000, required: true },
    { key: 'note', label: 'Nota interna (opcional)', rows: 2, max: 5000, hide: 'warning' },
];

const isCurrentPage = (href: string) => page.url.startsWith(href);
const menuCounts = computed(() => (page.props.adminCounts ?? {}) as Record<string, number>);
const badgeCount = (key?: string) => (key ? (menuCounts.value[key] ?? 0) : 0);
const usersReturnUrl = computed(() => {
    const currentParams = new URL(page.url, 'http://localhost').searchParams;
    const params = new URLSearchParams();
    for (const key of ['search', 'type', 'status', 'page']) {
        const value = currentParams.get(key);
        if (value) params.set(key, value);
    }
    const query = params.toString();
    return `/admin/users${query ? `?${query}` : ''}`;
});

function formatDate(value?: string | null) {
    if (!value) return '—';
    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? '—'
        : new Intl.DateTimeFormat('pt-PT', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(date);
}

const animalSizeLabels: Record<string, string> = {
    small: 'Pequeno',
    medium: 'Médio',
    large: 'Grande',
};

function animalFacts(animal: AdminAnimal) {
    const facts = [animalSizeLabels[animal.size.toLowerCase()] ?? animal.size];
    if (animal.sex) facts.push(animal.sex);
    if (animal.age != null) facts.push(`${animal.age} ${animal.age === 1 ? 'ano' : 'anos'}`);
    if (animal.weight != null) facts.push(`${Number(animal.weight).toLocaleString('pt-PT')} kg`);
    return facts;
}

const rating = computed(() => {
    const value = user.value?.average_rating;
    return value == null ? null : Number(value).toLocaleString('pt-PT', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
});

// Campos do cartão "Dados da conta"; Serviços só existem para cuidadores.
const details = computed(() => {
    const u = user.value;
    if (!u) return [];
    const items: { label: string; value: string | null; services?: AdminPetsitterService[] | null }[] = [
        { label: 'Email', value: u.email },
        { label: 'Telemóvel', value: u.phone || null },
        { label: 'Localização', value: u.location || null },
        { label: 'Registo', value: formatDate(u.created_at) },
        { label: 'Tipo de conta', value: typeLabels[u.type] },
        { label: 'Último acesso', value: u.last_login_at ? formatDate(u.last_login_at) : null },
    ];
    if (u.type === 'petsitter') {
        items.push({ label: 'Serviços', value: null, services: u.services });
    }
    return items;
});

const stats = computed(() => {
    const u = user.value;
    if (!u) return [];
    const items = [{ label: 'Reservas', value: String(u.counts?.bookings ?? 0) }];
    items.push(
        u.type === 'petsitter'
            ? { label: 'Avaliação', value: rating.value ? `★ ${rating.value} (${u.reviews_count ?? 0})` : '—' }
            : { label: 'Animais', value: String(u.counts?.animals ?? 0) },
    );
    items.push({ label: 'Denúncias', value: String(u.counts?.reports ?? 0) });
    return items;
});

// ---------- API ----------
async function apiRequest<T>(url: string, body?: unknown): Promise<T> {
    const xsrf = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    const response = await fetch(url, {
        method: body === undefined ? 'GET' : 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrf ? decodeURIComponent(xsrf[1]) : '',
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
    const payload: unknown = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = payload as ApiError;
        const firstValidationError = error.errors ? Object.values(error.errors).flat()[0] : undefined;
        throw new Error(firstValidationError ?? error.message ?? 'Não foi possível concluir o pedido.');
    }
    return payload as T;
}

async function loadDetails(id = props.userId) {
    const currentRequest = ++requestId;
    loading.value = true;
    loadError.value = '';
    user.value = null;
    notes.value = [];
    activeAction.value = null;
    noteDraft.value = '';
    noteError.value = '';
    try {
        const [userPayload, notesPayload] = await Promise.all([
            apiRequest<{ data: AdminUser }>(`/api/admin/users/${id}`),
            apiRequest<{ data: UserNote[] }>(`/api/admin/users/${id}/notes`),
        ]);
        if (currentRequest !== requestId) return;
        user.value = userPayload.data;
        notes.value = notesPayload.data;
    } catch (error) {
        if (currentRequest === requestId) {
            loadError.value = error instanceof Error ? error.message : 'Não foi possível carregar os dados deste utilizador.';
        }
    } finally {
        if (currentRequest === requestId) loading.value = false;
    }
}

function openAction(action: ModerationAction) {
    activeAction.value = action;
    actionError.value = '';
    Object.assign(actionForm, { duration_days: 7, reason: '', message: '', note: '' });
}

async function submitModeration() {
    const target = user.value;
    const action = activeAction.value;
    if (!target || !action) return;

    actionBusy.value = true;
    actionError.value = '';
    const payload = action === 'warning'
        ? { message: actionForm.message }
        : {
            reason: actionForm.reason,
            message: actionForm.message,
            note: actionForm.note || null,
            ...(action === 'suspend' ? { duration_days: actionForm.duration_days } : {}),
        };

    try {
        await apiRequest(`/api/admin/users/${target.id}/${action}`, payload);
        activeAction.value = null;
        if (target.id === props.userId) await loadDetails(target.id);
    } catch (error) {
        actionError.value = error instanceof Error ? error.message : 'Não foi possível aplicar esta ação.';
    } finally {
        actionBusy.value = false;
    }
}

async function saveNote() {
    const target = user.value;
    const note = noteDraft.value.trim();
    if (!target || !note) return;

    noteBusy.value = true;
    noteError.value = '';
    try {
        const response = await apiRequest<{ data: UserNote }>(`/api/admin/users/${target.id}/notes`, { note });
        if (target.id === props.userId) {
            notes.value.unshift(response.data);
            noteDraft.value = '';
        }
    } catch (error) {
        noteError.value = error instanceof Error ? error.message : 'Não foi possível guardar a nota.';
    } finally {
        noteBusy.value = false;
    }
}

watch(() => props.userId, (id) => void loadDetails(id));
onMounted(() => void loadDetails());
onUnmounted(() => { requestId++; });
</script>

<template>
    <Head :title="user ? `Utilizador · ${user.name}` : 'Detalhe do utilizador'" />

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
                    :class="{ active: isCurrentPage(item.href) }"
                    :aria-current="isCurrentPage(item.href) ? 'page' : undefined"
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
            <header class="top-bar">
                <Link :href="usersReturnUrl" class="back-link"><ChevronLeft :size="18" /> Voltar a Utilizadores</Link>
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

            <section v-if="loading" class="card state-card" aria-live="polite">A carregar os dados do utilizador…</section>
            <section v-else-if="loadError" class="card state-card state-error" role="alert">
                <p>{{ loadError }}</p>
                <button type="button" class="btn btn-primary" @click="loadDetails()">Tentar novamente</button>
            </section>

            <template v-else-if="user">
                <section class="card profile-card">
                    <img :src="user.avatar_url" :alt="`Foto de perfil de ${user.name}`" class="profile-avatar" />
                    <div class="profile-copy">
                        <h1>{{ user.name }}</h1>
                        <p class="profile-email">{{ user.email }}</p>
                        <div class="profile-pills">
                            <span class="type-pill" :class="`type-${user.type}`">{{ typeLabels[user.type] }}</span>
                            <span class="status-pill" :class="`status-${user.account_status}`">
                                <component :is="statusIcons[user.account_status]" :size="15" :stroke-width="2.5" />
                                {{ statusLabels[user.account_status] }}
                            </span>
                        </div>
                    </div>
                    <div class="profile-actions">
                        <button type="button" class="btn btn-primary" @click="openAction('warning')">Enviar aviso</button>
                        <button type="button" class="btn btn-primary" :disabled="user.account_status === 'banned'" @click="openAction('suspend')">Suspender conta</button>
                        <button type="button" class="btn btn-outline-danger" :disabled="user.account_status === 'banned'" @click="openAction('ban')">Banir conta</button>
                    </div>
                </section>

                <section v-if="user.account_status === 'suspended' || user.account_status === 'banned'" class="card notice-card">
                    <strong>{{ user.account_status === 'suspended' ? 'Motivo da suspensão' : 'Motivo do banimento' }}</strong>
                    <p>{{ user.suspension_reason || 'Não indicado' }}<span v-if="user.suspended_until"> · Até {{ formatDate(user.suspended_until) }}</span></p>
                </section>

                <form v-if="activeAction" class="card action-card" @submit.prevent="submitModeration">
                    <div class="action-heading">
                        <h2>{{ actionLabels[activeAction] }}</h2>
                        <button type="button" class="icon-button" aria-label="Fechar formulário" @click="activeAction = null"><X :size="19" /></button>
                    </div>
                    <label v-if="activeAction === 'suspend'" class="form-field">
                        <span>Duração da suspensão</span>
                        <select v-model.number="actionForm.duration_days" class="form-select" required>
                            <option v-for="d in [7, 15, 30]" :key="d" :value="d">{{ d }} dias</option>
                        </select>
                    </label>
                    <template v-for="f in fields" :key="f.key">
                        <label v-if="f.hide !== activeAction" class="form-field">
                            <span>{{ f.label }}</span>
                            <textarea v-model="actionForm[f.key]" class="form-control" :rows="f.rows" :maxlength="f.max" :required="f.required"></textarea>
                        </label>
                    </template>
                    <p v-if="actionError" class="form-error" role="alert">{{ actionError }}</p>
                    <div class="action-footer">
                        <button type="button" class="btn btn-outline-danger" :disabled="actionBusy" @click="activeAction = null">Cancelar</button>
                        <button type="submit" class="btn btn-primary" :disabled="actionBusy">
                            {{ actionBusy ? 'A processar…' : submitLabels[activeAction] }}
                        </button>
                    </div>
                </form>

                <div class="content-grid">
                    <div class="column">
                        <section class="card info-card">
                            <h2>Dados da conta</h2>
                            <dl class="detail-list">
                                <div v-for="item in details" :key="item.label">
                                    <dt>{{ item.label }}</dt>
                                    <dd v-if="item.label === 'Serviços' && item.services?.length">
                                        <ul class="service-list">
                                            <li v-for="service in item.services" :key="service.id">
                                                {{ service.type }} ({{ Number(service.price).toLocaleString('pt-PT', { maximumFractionDigits: 2 }) }} €)
                                            </li>
                                        </ul>
                                    </dd>
                                    <dd v-else :class="{ empty: !item.value }">{{ item.value || 'Não indicado' }}</dd>
                                </div>
                            </dl>
                        </section>

                        <section v-if="user.type === 'owner'" class="card info-card">
                            <h2>Animais</h2>
                            <ul v-if="user.animals.length" class="animal-list">
                                <li v-for="animal in user.animals" :key="animal.id" class="animal-item">
                                    <img v-if="animal.photo" :src="animal.photo" :alt="animal.name" class="animal-photo" />
                                    <span v-else class="animal-photo animal-photo-empty" aria-hidden="true">🐾</span>
                                    <div class="animal-copy">
                                        <strong>{{ animal.name }}</strong>
                                        <p>{{ animal.species }} · {{ animal.breed }}</p>
                                        <p class="animal-facts">{{ animalFacts(animal).join(' · ') }}</p>
                                        <p v-if="animal.special_needs" class="animal-needs">
                                            <strong>Necessidades especiais:</strong> {{ animal.special_needs }}
                                        </p>
                                    </div>
                                </li>
                            </ul>
                            <p v-else class="muted-copy">Este utilizador ainda não tem animais associados.</p>
                        </section>

                        <section v-if="user.type === 'petsitter'" class="card info-card">
                            <h2>Publicações</h2>
                            <ul v-if="user.posts?.length" class="animal-list">
                                <li v-for="post in user.posts" :key="post.id" class="animal-item">
                                    <img v-if="post.photos.length" :src="post.photos[0]" :alt="post.title || 'Publicação'" class="animal-photo" />
                                    <span v-else class="animal-photo animal-photo-empty" aria-hidden="true">📝</span>
                                    <div class="animal-copy">
                                        <strong>{{ post.title || 'Sem título' }}</strong>
                                        <p class="animal-facts">
                                            {{ formatDate(post.created_at) }}<span v-if="post.photos.length"> · {{ post.photos.length }} {{ post.photos.length === 1 ? 'foto' : 'fotos' }}</span>
                                        </p>
                                        <p class="post-description">{{ post.description }}</p>
                                    </div>
                                </li>
                            </ul>
                            <p v-else class="muted-copy">Este cuidador ainda não publicou nada.</p>
                        </section>

                        <section class="card info-card">
                            <h2>Notas internas</h2>
                            <ul v-if="notes.length" class="notes-list">
                                <li v-for="note in notes" :key="note.id">{{ formatDate(note.created_at) }} · {{ note.note }}</li>
                            </ul>
                            <p v-else class="muted-copy notes-empty">Ainda não existem notas internas.</p>
                            <form class="note-form" @submit.prevent="saveNote">
                                <div class="note-field">
                                    <textarea
                                        v-model="noteDraft"
                                        class="notice-card.selected"
                                        rows="2"
                                        maxlength="5000"
                                        placeholder="Escrever nova nota…"
                                        aria-label="Escrever nova nota"
                                        @keydown.meta.enter.prevent="saveNote"
                                        @keydown.ctrl.enter.prevent="saveNote"
                                    ></textarea>
                                    <button
                                        type="submit"
                                        class="patudo-icon-action patudo-icon-action-add note-submit"
                                        :disabled="noteBusy || !noteDraft.trim()"
                                        :aria-label="noteBusy ? 'A guardar nota' : 'Guardar nota'"
                                        title="Guardar nota (Cmd/Ctrl + Enter)"
                                    >
                                        <SendHorizontal :size="20" />
                                    </button>
                                </div>
                                <p v-if="noteError" class="form-error" role="alert">{{ noteError }}</p>
                            </form>
                        </section>
                    </div>

                    <div class="column">
                        <div class="stat-grid">
                            <div v-for="stat in stats" :key="stat.label" class="card stat-card">
                                <span>{{ stat.label }}</span>
                                <strong>{{ stat.value }}</strong>
                            </div>
                        </div>

                        <section v-if="user.type === 'petsitter'" class="card info-card">
                            <div class="review-title-row">
                                <h2>Avaliações</h2>
                                <span>{{ user.reviews_count ?? 0 }} consideradas na média</span>
                            </div>
                            <ul v-if="user.reviews.length" class="review-list">
                                <li v-for="review in user.reviews" :key="review.id" class="review-item">
                                    <div class="review-heading">
                                        <strong class="review-rating">★ {{ review.star_rating }}/5</strong>
                                        <span class="review-status" :class="`review-status-${review.status}`">
                                            {{ reviewStatusLabels[review.status] }}
                                        </span>
                                    </div>
                                    <p class="review-author">{{ review.author || 'Autor não disponível' }} · {{ formatDate(review.created_at) }}</p>
                                    <p class="review-comment">{{ review.comment || 'Sem comentário.' }}</p>
                                </li>
                            </ul>
                            <p v-else class="muted-copy">Este cuidador ainda não recebeu avaliações.</p>
                        </section>

                        <section class="card info-card">
                            <h2>Atividade recente</h2>
                            <ul v-if="user.recent_activity?.length" class="activity-list">
                                <li v-for="(activity, index) in user.recent_activity" :key="`${activity.type}-${activity.id}-${index}`">
                                    <span class="activity-dot"></span>
                                    <span>{{ activity.description }}</span>
                                    <time :datetime="activity.created_at">{{ formatDate(activity.created_at) }}</time>
                                </li>
                            </ul>
                            <p v-else class="muted-copy">Ainda não existe atividade registada.</p>
                        </section>
                    </div>
                </div>
            </template>
        </main>
    </div>
</template>

<style scoped>
.admin-shell {
    --line: #e9b99a;
    --line-soft: #f1d3bd;
    display: flex;
    flex-direction: row;
    overflow: visible;
    min-height: 100vh;
    color: var(--patudo-castanhoDark, #2e1d14);
}

/* Conteúdo */
.top-bar {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    margin-bottom: 20px;
}

.back-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 22px;
    color: inherit;
    font-size: 0.85rem;
    font-weight: 600;
    text-decoration: none;
}

.back-link:hover {
    text-decoration: underline;
}

.card {
    border: 2px solid var(--patudo-terracota, #c2410c);
    border-radius: 22px;
    background: #fffaf3;
}

/* Mesmo tamanho e formato em todos os botões (cores e hovers continuam a vir do app.css) */
.btn {
    --bs-btn-font-size: 0.8rem;
    --bs-btn-font-weight: 600;
    border-radius: 25px;
    font-size: var(--bs-btn-font-size);
    font-weight: var(--bs-btn-font-weight);
    line-height: normal;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 40px;
    padding: 0 1.6rem;
}

/* Cartão do perfil */
.profile-card {
    display: flex;
    flex-direction: row;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px 22px;
    padding: 22px 26px;
}

.profile-avatar {
    display: inline-flex;
    width: 80px;
    height: 80px;
    flex: 0 0 80px;
    align-items: center;
    justify-content: center;
    border: 1.5px solid var(--patudo-castanhoDark, #2e1d14);
    border-radius: 50%;
    background: #f9d7ae;
    object-fit: cover;
}

.profile-copy {
    min-width: 0;
}

.profile-copy h1 {
    margin: 0;
    font-size: clamp(1.35rem, 2.4vw, 1.6rem);
    font-weight: 600;
    line-height: 1.15;
}

.profile-email {
    margin: 6px 0 0;
    color: var(--patudo-castanhoMid, #7a6657);
    font-size: 0.85rem;
    overflow-wrap: anywhere;
}

.profile-pills {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 10px;
}

.type-pill,
.status-pill {
    display: inline-flex;
    height: 27px;
    align-items: center;
    gap: 6px;
    padding: 0 14px;
    border: 2px solid transparent;
    border-radius: 999px;
    font-size: 0.78rem;
    font-weight: 600;
}

.type-pill {
    border-color: var(--patudo-castanhoDark, #2e1d14);
    background: #fffaf3;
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
    border-color: var(--patudo-castanhoDark, #2e1d14);
    background: var(--patudo-castanhoDark, #2e1d14);
    color: #fff;
}

.status-active {
    border-color: var(--patudo-verde, #4f6f52);
    background: var(--patudo-verde, #4f6f52);
    color: #fff;
}

.status-pending {
    border-color: var(--line);
    background: #fffaf3;
}

.status-suspended {
    border-color: #ef4444;
    background: #ef4444;
    color: #fff;
}

.status-banned {
    border-color: #9e3d3d;
    background: #9e3d3d;
    color: #fff;
}

.profile-actions {
    display: flex;
    align-self: flex-start;
    flex-wrap: wrap;
    gap: 12px;
    margin-left: auto;
}

.notice-card {
    margin-top: 14px;
    padding: 14px 24px;
    font-size: 0.82rem;
}

.notice-card.selected {
    background: var(--patudo-terracota);
    color: #fff;
}

.notice-card p {
    margin: 4px 0 0;
    color: var(--patudo-castanhoMid, #7a6657);
}

/* Formulário de moderação */
.action-card {
    display: grid;
    gap: 12px;
    margin-top: 14px;
    padding: 18px 24px;
}

.action-heading,
.action-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.action-heading h2 {
    margin: 0;
    font-size: 1.05rem;
}

.action-footer {
    justify-content: flex-end;
}

.icon-button {
    display: inline-flex;
    width: 34px;
    height: 34px;
    align-items: center;
    justify-content: center;
    border: 0;
    border-radius: 50%;
    background: transparent;
    color: inherit;
    cursor: pointer;
}

.icon-button:hover {
    background: #f7e7d8;
}

.form-field {
    display: grid;
    gap: 7px;
    color: var(--patudo-castanhoMid, #7a6657);
    font-size: 0.76rem;
    font-weight: 600;
}

.form-field textarea,
.form-field select,
.note-form textarea {
    width: 100%;
    padding: 10px 11px;
    border: 1.5px solid var(--line);
    border-radius: 10px;
    background-color: #fffaf3;
    color: inherit;
    font: inherit;
    font-size: 0.82rem;
    resize: vertical;
}

.form-field textarea:focus,
.form-field select:focus,
.note-form textarea:focus {
    outline: 3px solid rgb(194 65 12 / 18%);
    border-color: var(--patudo-terracota, #c2410c);
}

.form-error {
    margin: 0;
    color: #a52e20;
    font-size: 0.8rem;
}

/* Grelha de conteúdo */
.content-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: start;
    gap: 16px;
    margin-top: 16px;
}

.column {
    display: grid;
    align-content: start;
    gap: 16px;
}

.info-card {
    padding: 20px 24px 24px;
}

.info-card h2 {
    margin: 0 0 12px;
    font-size: 1.15rem;
    font-weight: 600;
}

.animal-list {
    display: grid;
    gap: 12px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.animal-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding-bottom: 12px;
    border-bottom: 1.5px solid var(--line);
}

.animal-item:last-child {
    padding-bottom: 0;
    border-bottom: 0;
}

.animal-photo {
    display: inline-flex;
    width: 58px;
    height: 58px;
    flex: 0 0 58px;
    align-items: center;
    justify-content: center;
    border-radius: 14px;
    background: #f9d7ae;
    object-fit: cover;
}

.animal-photo-empty {
    font-size: 1.5rem;
}

.animal-copy {
    min-width: 0;
    font-size: 0.85rem;
}

.animal-copy p {
    margin: 3px 0 0;
    color: var(--patudo-castanhoMid, #7a6657);
    overflow-wrap: anywhere;
}

.animal-copy .animal-needs {
    margin-top: 6px;
    font-size: 0.78rem;
}

/* Publicações do cuidador (usam o mesmo cartão dos animais); o texto fica limitado a 3 linhas */
.animal-copy .post-description {
    display: -webkit-box;
    margin-top: 6px;
    overflow: hidden;
    color: var(--patudo-castanhoDark, #2e1d14);
    white-space: pre-line;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 3;
    line-clamp: 3;
}

.review-title-row,
.review-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}

.review-title-row h2 {
    margin-bottom: 12px;
}

.review-title-row > span {
    margin-bottom: 12px;
    color: var(--patudo-castanhoMid, #7a6657);
    font-size: 0.75rem;
}

.review-list {
    display: grid;
    gap: 12px;
    margin: 0;
    padding: 0;
    list-style: none;
}

.review-item {
    padding-bottom: 12px;
    border-bottom: 1.5px solid var(--line);
}

.review-item:last-child {
    padding-bottom: 0;
    border-bottom: 0;
}

.review-rating {
    color: var(--patudo-terracota, #c2410c);
    font-size: 0.9rem;
}

.review-status {
    padding: 3px 8px;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 600;
}

.review-status-published {
    color: #35553a;
    background: #e4efe4;
}

.review-status-flagged {
    color: #79500d;
    background: #fff0c9;
}

.review-status-removed {
    color: #7b342e;
    background: #f7e1dc;
}

.review-author,
.review-comment {
    margin: 5px 0 0;
    font-size: 0.82rem;
    overflow-wrap: anywhere;
}

.review-author {
    color: var(--patudo-castanhoMid, #7a6657);
}

.review-comment {
    white-space: pre-wrap;
}

.detail-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px 20px;
    margin: 0;
}

.detail-list dt {
    color: var(--patudo-castanhoMid, #7a6657);
    font-size: 0.7rem;
    font-weight: 600;
}

.detail-list dd {
    margin: 2px 0 0;
    font-size: 0.95rem;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.detail-list dd.empty {
    color: var(--patudo-castanhoMid, #7a6657);
    font-weight: 500;
}

.service-list {
    display: grid;
    gap: 4px;
    margin: 0;
    padding-left: 18px;
    list-style: disc;
}

.service-list li::first-letter {
    text-transform: uppercase;
}

.stat-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}

.stat-card {
    display: grid;
    gap: 4px;
    padding: 14px 16px 12px;
}

.stat-card span {
    color: #5a4636;
    font-size: 0.7rem;
    font-weight: 600;
}

.stat-card strong {
    font-size: 1.8rem;
    font-weight: 600;
    line-height: 1.1;
}

.activity-list {
    margin: 0;
    padding: 0;
    list-style: none;
}

.activity-list li {
    display: grid;
    grid-template-columns: 9px minmax(0, 1fr) auto;
    align-items: center;
    gap: 12px;
    padding: 11px 0;
    border-bottom: 1.5px solid var(--line);
    font-size: 0.88rem;
}

.activity-list li:last-child {
    border-bottom: 0;
}

.activity-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: var(--patudo-terracota, #c2410c);
}

.activity-list time {
    color: var(--patudo-castanhoMid, #7a6657);
    font-size: 0.75rem;
    white-space: nowrap;
}

.muted-copy {
    margin: 0;
    color: var(--patudo-castanhoMid, #7a6657);
    font-size: 0.82rem;
}

/* Notas */
.notes-list {
    display: grid;
    gap: 6px;
    margin: 0 0 12px;
    padding: 0;
    color: var(--patudo-castanhoMid, #7a6657);
    font-size: 0.78rem;
    list-style: none;
}

.notes-empty {
    margin-bottom: 12px;
}

.note-form {
    display: grid;
    gap: 8px;
}

.note-field {
    position: relative;
}

.note-submit {
    position: absolute;
    right: 8px;
    bottom: 8px;
}

.note-form textarea {
    min-height: 64px;
    padding-right: 52px;
    border: 1.5px solid var(--patudo-terracota, #c2410c);
    background-color: #fffaf3;
}

.note-form textarea::placeholder {
    color: var(--patudo-castanhoMid, #7a6657);
}

.state-card {
    padding: 21px;
    color: var(--patudo-castanhoMid, #7a6657);
    text-align: center;
}

.state-card p {
    margin: 0 0 12px;
}

.state-error {
    border-color: #e3a9a0;
    color: #972b35;
}

@media (max-width: 1100px) {
    .content-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 700px) {
    .profile-card,
    .info-card {
        padding-right: 17px;
        padding-left: 17px;
    }

    .profile-actions {
        width: 100%;
        margin-left: 0;
    }
}

@media (max-width: 480px) {
    .detail-list,
    .stat-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .activity-list li {
        grid-template-columns: 9px minmax(0, 1fr);
    }

    .activity-list time {
        grid-column: 2;
    }
}
</style>
