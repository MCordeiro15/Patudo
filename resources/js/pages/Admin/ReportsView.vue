<!-- Página do administrador para analisar denúncias: lista à esquerda e detalhe à direita (dados de /api/admin/reports). -->
<!-- Admin page to review reports: list on the left and details on the right (data from /api/admin/reports). -->
<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronRight, Search, X } from '@lucide/vue';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import logoPatudo from '../../../../assets/logoPatudo.svg';

type ReportStatus = 'open' | 'in_progress' | 'closed' | 'archived';
type ReportTab = 'open' | 'in_progress' | 'closed';
type AccountType = 'owner' | 'petsitter' | 'admin';
type ReportAction = 'warning' | 'suspend';

interface SuspensionForm {
    duration_days: number | null;
    reason: string;
    message: string;
    notify_reporter: boolean;
}

interface ReportUser {
    id: number;
    name: string;
    email?: string;
    type?: AccountType;
    location?: string | null;
}

interface ReportReview {
    star_rating: number;
}

interface AdminReport {
    id: number;
    subject: string;
    description: string | null;
    status: ReportStatus;
    created_at: string;
    updated_at?: string;
    reporter: ReportUser | null;
    reported_user: ReportUser | null;
}

interface ReportedUserDetails extends ReportUser {
    bookings?: unknown[];
    reviews?: ReportReview[];
    previous_reports?: AdminReport[];
}

interface ReportDetails extends Omit<AdminReport, 'reported_user'> {
    reported_user: ReportedUserDetails | null;
}

// ---------- DADOS DE TESTE (só para ver o aspeto da página) ----------
// Pôr a false (e apagar este bloco) quando o back-end tiver denúncias reais.
const USE_MOCK_DATA = true;

const hoursAgo = (hours: number) => new Date(Date.now() - hours * 60 * 60 * 1000).toISOString();

const mockPeople: ReportUser[] = [
    { id: 11, name: 'Marta Figueiredo', email: 'marta.figueiredo@example.com', type: 'owner', location: 'Ponta Delgada' },
    { id: 12, name: 'João Medeiros', email: 'joao.medeiros@example.com', type: 'petsitter', location: 'Ribeira Grande' },
    { id: 13, name: 'Beatriz Almeida', email: 'beatriz.almeida@example.com', type: 'owner', location: 'Lagoa' },
    { id: 14, name: 'Rui Cabral', email: 'rui.cabral@example.com', type: 'petsitter', location: 'Ponta Delgada' },
    { id: 15, name: 'Inês Tavares', email: 'ines.tavares@example.com', type: 'owner', location: 'Vila Franca do Campo' },
    { id: 16, name: 'Duarte Pacheco', email: 'duarte.pacheco@example.com', type: 'petsitter', location: 'Nordeste' },
    { id: 17, name: 'Sofia Raposo', email: 'sofia.raposo@example.com', type: 'owner', location: 'Povoação' },
    { id: 18, name: 'Tiago Furtado', email: 'tiago.furtado@example.com', type: 'petsitter', location: 'Lagoa' },
];

const mockSubjects: { subject: string; description: string }[] = [
    { subject: 'Conduta inadequada', description: 'O cuidador usou linguagem ofensiva no chat depois de eu cancelar a reserva com antecedência.' },
    { subject: 'Informação falsa', description: 'As fotografias do anúncio não são do espaço onde o meu cão ficou alojado.' },
    { subject: 'Mensagens indesejadas', description: 'Continua a enviar-me mensagens depois de eu lhe pedir para parar de me contactar.' },
    { subject: 'Cuidador não apareceu', description: 'O cuidador não compareceu na hora combinada e deixou de responder às mensagens durante todo o dia.' },
    { subject: 'Pagamento fora da plataforma', description: 'Pediu-me para pagar por transferência bancária direta, fora do Patudo, com a promessa de um desconto.' },
    { subject: 'Animal devolvido com ferimentos', description: 'O meu gato voltou com uma pata magoada e o cuidador não me avisou de nada durante a estadia.' },
];

// idade (em horas) e estado de cada denúncia de teste
const mockSeeds: { hours: number; status: ReportStatus }[] = [
    { hours: 3, status: 'open' },
    { hours: 30, status: 'open' },
    { hours: 55, status: 'open' },
    { hours: 80, status: 'in_progress' },
    { hours: 120, status: 'in_progress' },
    { hours: 20, status: 'closed' },
    { hours: 70, status: 'closed' },
    { hours: 300, status: 'closed' },
    { hours: 400, status: 'archived' },
];

const mockReports = ref<ReportDetails[]>(
    mockSeeds.map((seed, index) => {
        const subject = mockSubjects[index % mockSubjects.length];
        return {
            id: 241 - index,
            subject: subject.subject,
            description: subject.description,
            status: seed.status,
            created_at: hoursAgo(seed.hours),
            updated_at: hoursAgo(seed.hours / 2),
            reporter: mockPeople[(index * 2) % mockPeople.length],
            reported_user: mockPeople[(index * 2 + 1) % mockPeople.length],
        };
    }),
);

const mockDelay = () => new Promise<void>((resolve) => setTimeout(resolve, 250));

// o mesmo que ReportsController::index para um separador da API ("open" inclui "in_progress")
const mockFetchReports = async (apiTab: 'open' | 'closed'): Promise<AdminReport[]> => {
    await mockDelay();
    const statuses: ReportStatus[] = apiTab === 'open' ? ['open', 'in_progress'] : ['closed'];
    return mockReports.value.filter((report) => statuses.includes(report.status));
};

// o mesmo que ReportsController::show (reservas, avaliações e denúncias anteriores do denunciado)
const mockFetchDetails = async (reportId: number): Promise<ReportDetails> => {
    await mockDelay();
    const report = mockReports.value.find((item) => item.id === reportId);
    if (!report) throw new Error('Denúncia não encontrada.');
    const reportedUser = report.reported_user;
    if (!reportedUser) return report;

    const previousReports = mockReports.value.filter(
        (item) => item.reported_user?.id === reportedUser.id && item.id !== report.id,
    );
    return {
        ...report,
        reported_user: {
            ...reportedUser,
            bookings: Array.from({ length: 4 + (reportedUser.id % 11) }),
            reviews: [{ star_rating: 5 }, { star_rating: 4 }, { star_rating: 4.5 }, { star_rating: 3.5 }],
            previous_reports: previousReports,
        },
    };
};

const mockPost = async (url: string) => {
    await mockDelay();
    const statusMatch = url.match(/reports\/(\d+)\/(archive|close)$/);
    if (!statusMatch) return;
    const report = mockReports.value.find((item) => item.id === Number(statusMatch[1]));
    if (!report) return;
    report.status = statusMatch[2] === 'close' ? 'closed' : 'archived';
    report.updated_at = new Date().toISOString();
};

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

// mensagem de erro devolvida pela API (ou a mensagem por omissão)
async function readErrorMessage(response: Response, fallback: string): Promise<string> {
    const payload: { message?: string } | null = await response.json().catch(() => null);
    return payload?.message ?? `${fallback} (erro ${response.status}).`;
}

// POST com cookie CSRF; devolve um erro com a mensagem da API quando falha
async function postJson(url: string, body: Record<string, unknown>) {
    if (USE_MOCK_DATA) return mockPost(url);

    await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
    const response = await apiFetch(url, { method: 'POST', body: JSON.stringify(body) });
    if (!response.ok) throw new Error(await readErrorMessage(response, 'Não foi possível concluir a ação'));
}

// ---------- Sidebar ----------
const inertiaPage = usePage();

const menu = computed(() => [
    { label: 'Utilizadores', href: '/admin/users' },
    { label: 'Verificações', href: '/admin/petsitters/pending', badge: inertiaPage.props.adminCounts?.pending_petsitters },
    { label: 'Reservas', href: '/admin/bookings' },
    { label: 'Avaliações', href: '/admin/reviews' },
    { label: 'Denúncias', href: '/admin/reports', badge: inertiaPage.props.adminCounts?.open_reports, active: true },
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
const statusLabels: Record<ReportStatus, string> = {
    open: 'Aberta',
    in_progress: 'Em análise',
    closed: 'Resolvida',
    archived: 'Arquivada',
};

const accountTypeLabels: Record<AccountType, string> = {
    owner: 'Dono',
    petsitter: 'Cuidador',
    admin: 'Administrador',
};

const suspensionReasons = [
    'Conduta inadequada',
    'Informação falsa',
    'Mensagens indesejadas',
    'Assédio ou comportamento abusivo',
    'Fraude ou tentativa de burla',
    'Outro',
];

const reports = ref<AdminReport[]>([]);
const tab = ref<ReportTab>('open');
const search = ref('');
const loading = ref(false);
const error = ref('');

const selectedId = ref<number | null>(null);
const details = ref<ReportDetails | null>(null);
const detailsLoading = ref(false);
const detailsError = ref('');

// notas e formulários da denúncia selecionada
const internalNote = ref('');
const activeAction = ref<ReportAction | null>(null);
const warningMessage = ref('');
const suspensionForm = reactive<SuspensionForm>({
    duration_days: 7,
    reason: '',
    message: '',
    notify_reporter: true,
});
const busy = ref(false);
const actionError = ref('');
const actionSuccess = ref('');

// só a resposta do último pedido é usada (evita resultados antigos a sobrepor-se)
let listRequestId = 0;
let detailsRequestId = 0;

const WEEK_IN_MILLISECONDS = 7 * 24 * 60 * 60 * 1000;
const NEW_REPORT_HOURS = 24;

const openCount = computed(() => reports.value.filter((report) => report.status === 'open').length);

const tabs = computed<{ key: ReportTab; label: string }[]>(() => [
    { key: 'open', label: `Abertas (${openCount.value})` },
    { key: 'in_progress', label: 'Em análise' },
    { key: 'closed', label: 'Resolvidas' },
]);

// lista do separador atual, com pesquisa por assunto, descrição ou nomes (mais recentes primeiro)
const filteredReports = computed(() => {
    const term = search.value.trim().toLowerCase();
    return reports.value
        .filter((report) => report.status === tab.value)
        .filter(
            (report) =>
                !term ||
                [report.subject, report.description, report.reporter?.name, report.reported_user?.name]
                    .join(' ')
                    .toLowerCase()
                    .includes(term),
        )
        .sort((first, second) => new Date(second.created_at).getTime() - new Date(first.created_at).getTime());
});

const selectedReport = computed(() => reports.value.find((report) => report.id === selectedId.value) ?? null);

const resolvedThisWeek = computed(
    () =>
        reports.value.filter(
            (report) =>
                report.status === 'closed' &&
                Date.now() - new Date(report.updated_at ?? report.created_at).getTime() <= WEEK_IN_MILLISECONDS,
        ).length,
);

// GET /api/admin/reports (a API junta "open" e "in_progress" no separador "open")
const fetchReports = async (apiTab: 'open' | 'closed'): Promise<AdminReport[]> => {
    if (USE_MOCK_DATA) return mockFetchReports(apiTab);

    const params = new URLSearchParams({ tab: apiTab, per_page: '100' });
    const response = await apiFetch(`/api/admin/reports?${params}`);
    if (!response.ok) throw new Error(`Erro ${response.status}`);
    const json: { data: AdminReport[] } = await response.json();
    return json.data;
};

const loadReports = async () => {
    const current = ++listRequestId;
    loading.value = true;
    error.value = '';

    try {
        const [openReports, closedReports] = await Promise.all([fetchReports('open'), fetchReports('closed')]);
        if (current !== listRequestId) return;
        reports.value = [...openReports, ...closedReports];
    } catch (cause) {
        if (current !== listRequestId) return;
        error.value = `Não foi possível carregar as denúncias (${(cause as Error).message}).`;
    } finally {
        if (current === listRequestId) loading.value = false;
    }
};

const setTab = (value: ReportTab) => {
    tab.value = value;
};

// ---------- Detalhe ----------
const resetActionForms = () => {
    internalNote.value = '';
    activeAction.value = null;
    warningMessage.value = '';
    Object.assign(suspensionForm, { duration_days: 7, reason: '', message: '', notify_reporter: true });
    actionError.value = '';
    actionSuccess.value = '';
};

// GET /api/admin/reports/{id}: carrega as partes envolvidas, as reservas, as avaliações e as denúncias anteriores
const selectReport = async (report: AdminReport) => {
    const current = ++detailsRequestId;
    selectedId.value = report.id;
    details.value = null;
    detailsError.value = '';
    detailsLoading.value = true;
    resetActionForms();

    try {
        let reportDetails: ReportDetails;
        if (USE_MOCK_DATA) {
            reportDetails = await mockFetchDetails(report.id);
        } else {
            const response = await apiFetch(`/api/admin/reports/${report.id}`);
            if (!response.ok) throw new Error(await readErrorMessage(response, 'Não foi possível carregar os detalhes'));
            const json: { data: ReportDetails } = await response.json();
            reportDetails = json.data;
        }
        if (current === detailsRequestId) details.value = reportDetails;
    } catch (cause) {
        if (current === detailsRequestId) detailsError.value = (cause as Error).message;
    } finally {
        if (current === detailsRequestId) detailsLoading.value = false;
    }
};

// mantém sempre uma denúncia selecionada da lista visível (a primeira, se a atual sair da lista)
watch(filteredReports, (list) => {
    if (list.some((report) => report.id === selectedId.value)) return;
    if (list.length) {
        void selectReport(list[0]);
        return;
    }
    detailsRequestId++;
    selectedId.value = null;
    details.value = null;
    detailsLoading.value = false;
    resetActionForms();
});

// ---------- Ações ----------
// corre uma ação sobre a denúncia aberta e recarrega a lista e os contadores
const performAction = async (work: () => Promise<void>, successMessage = '') => {
    busy.value = true;
    actionError.value = '';
    actionSuccess.value = '';
    try {
        await work();
        await loadReports();
        if (!USE_MOCK_DATA) void router.reload({ only: ['adminCounts'] });
        actionSuccess.value = successMessage;
    } catch (cause) {
        actionError.value = (cause as Error).message;
    } finally {
        busy.value = false;
    }
};

const openAction = (action: ReportAction) => {
    if (action === 'suspend') {
        Object.assign(suspensionForm, { duration_days: 7, reason: '', message: '', notify_reporter: true });
    }
    activeAction.value = action;
    actionError.value = '';
    actionSuccess.value = '';
};

const closeSuspendModal = () => {
    if (busy.value) return;
    activeAction.value = null;
    actionError.value = '';
};

// POST /api/admin/reports/{id}/archive
const archiveReport = (report: AdminReport) =>
    performAction(async () => {
        await postJson(`/api/admin/reports/${report.id}/archive`, { note: internalNote.value.trim() || undefined });
        resetActionForms();
    });

// POST /api/admin/reports/{id}/warning: aviso ao utilizador denunciado (a nota interna vai junto)
const sendWarning = (report: AdminReport) => {
    if (!warningMessage.value.trim()) return Promise.resolve();
    return performAction(async () => {
        await postJson(`/api/admin/reports/${report.id}/warning`, {
            message: warningMessage.value.trim(),
            note: internalNote.value.trim() || undefined,
        });
        resetActionForms();
    }, 'Aviso enviado ao utilizador denunciado.');
};

// POST /api/admin/users/{id}/suspend e depois /api/admin/reports/{id}/close (a denúncia fica resolvida)
const suspendAccount = (report: AdminReport, reportedUser: ReportUser) => {
    if (!suspensionForm.reason.trim() || !suspensionForm.message.trim()) return Promise.resolve();
    return performAction(async () => {
        await postJson(`/api/admin/users/${reportedUser.id}/suspend`, {
            duration_days: suspensionForm.duration_days,
            reason: suspensionForm.reason.trim(),
            message: suspensionForm.message.trim(),
            note: internalNote.value.trim() || undefined,
        });
        await postJson(`/api/admin/reports/${report.id}/close`, {});
        resetActionForms();
    });
};

const canSubmitSuspension = computed(
    () => Boolean(suspensionForm.reason.trim() && suspensionForm.message.trim()),
);

// ---------- Formatação ----------
// "há 2 h" (lista) e "há 2 horas" (detalhe)
const formatAgo = (isoDate: string, long: boolean): string => {
    const minutes = Math.max(0, Math.floor((Date.now() - new Date(isoDate).getTime()) / 60000));
    if (minutes < 1) return 'agora';
    if (minutes < 60) return long ? `há ${minutes} ${minutes === 1 ? 'minuto' : 'minutos'}` : `há ${minutes} min`;
    const hours = Math.floor(minutes / 60);
    if (hours < 24) return long ? `há ${hours} ${hours === 1 ? 'hora' : 'horas'}` : `há ${hours} h`;
    const days = Math.floor(hours / 24);
    if (days < 7) return `há ${days} ${days === 1 ? 'dia' : 'dias'}`;
    const weeks = Math.floor(days / 7);
    return `há ${weeks} ${weeks === 1 ? 'semana' : 'semanas'}`;
};

// "Nova": denúncia ainda aberta e criada nas últimas 24 horas
const isNewReport = (report: AdminReport) =>
    report.status === 'open' && Date.now() - new Date(report.created_at).getTime() < NEW_REPORT_HOURS * 60 * 60 * 1000;

const userSubtitle = (user: ReportUser | null | undefined) => {
    if (!user) return '';
    return `${user.type ? accountTypeLabels[user.type] : 'Utilizador'} · ${user.location || 'Sem localização'}`;
};

const reportedStats = computed(() => {
    const reportedUser = details.value?.reported_user;
    if (!reportedUser) return null;

    const ratings = (reportedUser.reviews ?? []).map((review) => Number(review.star_rating));
    const average = ratings.length ? ratings.reduce((sum, rating) => sum + rating, 0) / ratings.length : null;

    return {
        bookings: reportedUser.bookings?.length ?? 0,
        rating: average === null ? '—' : `★ ${average.toFixed(1).replace('.', ',')}`,
        previous: reportedUser.previous_reports?.length ?? 0,
    };
});

const canSuspend = computed(() => Boolean(details.value?.reported_user) && selectedReport.value?.status !== 'archived');

onMounted(() => {
    void loadReports();
});
</script>

<template>
    <Head title="Denúncias — Administração" />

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

        <main class="patudo-content admin-main">
            <header class="main-header">
                <h1>Denúncias</h1>
                <div class="admin-user">
                    <span>{{ adminName }}</span>
                    <img v-if="adminAvatar" :src="adminAvatar" :alt="adminName" class="avatar avatar-admin" />
                    <div v-else class="avatar avatar-admin"></div>
                </div>
            </header>

            <!-- Separadores e pesquisa -->
            <div class="toolbar">
                <div class="tabs" role="group" aria-label="Filtrar por estado">
                    <button
                        v-for="item in tabs"
                        :key="item.key"
                        type="button"
                        class="tab"
                        :class="{ active: tab === item.key }"
                        :aria-pressed="tab === item.key"
                        @click="setTab(item.key)"
                    >
                        {{ item.label }}
                    </button>
                </div>

                <label class="search-field">
                    <Search :size="18" />
                    <input v-model="search" type="search" placeholder="Pesquisar denúncia" aria-label="Pesquisar denúncia" />
                    <button v-if="search" type="button" class="icon-button" aria-label="Limpar pesquisa" @click="search = ''">
                        <X :size="15" />
                    </button>
                </label>
            </div>

            <div class="content">
                <!-- Lista de denúncias -->
                <div class="list-col">
                    <p v-if="error" class="state text-danger" role="alert">
                        {{ error }}
                        <button type="button" class="view-account" @click="loadReports">Tentar novamente</button>
                    </p>
                    <p v-if="loading && !reports.length" class="state">A carregar...</p>
                    <p v-else-if="!filteredReports.length" class="state">Não existem denúncias nesta lista.</p>

                    <button
                        v-for="report in filteredReports"
                        :key="report.id"
                        type="button"
                        class="list-item"
                        :class="{ selected: report.id === selectedId }"
                        :aria-current="report.id === selectedId ? 'true' : undefined"
                        @click="selectReport(report)"
                    >
                        <div class="list-text">
                            <strong>{{ report.subject }}</strong>
                            <small>{{ report.reported_user?.name ?? 'Utilizador removido' }} · {{ formatAgo(report.created_at, false) }}</small>
                        </div>
                        <span v-if="isNewReport(report)" class="badge-new">Nova</span>
                        <ChevronRight v-else :size="24" />
                    </button>

                    <div class="week-card">
                        <small>Resolvidas esta semana</small>
                        <strong>{{ resolvedThisWeek }}</strong>
                    </div>
                </div>

                <!-- Detalhe da denúncia -->
                <section class="detail">
                    <template v-if="selectedReport">
                        <div class="detail-head">
                            <div class="detail-title">
                                <h2>{{ selectedReport.subject }}</h2>
                                <small>
                                    Denúncia #{{ String(selectedReport.id).padStart(4, '0') }} · {{ formatAgo(selectedReport.created_at, true) }}
                                </small>
                            </div>
                            <span class="status-pill" :class="`status-pill--${selectedReport.status}`">
                                <i class="dot"></i>{{ statusLabels[selectedReport.status] }}
                            </span>
                        </div>

                        <p v-if="detailsLoading" class="state">A carregar detalhes...</p>
                        <p v-else-if="detailsError" class="state text-danger" role="alert">{{ detailsError }}</p>

                        <template v-else-if="details">
                            <h3 class="section-title">Partes envolvidas</h3>
                            <div class="parties">
                                <div class="party-card">
                                    <div class="party-head">
                                        <span class="party-label">Denunciado</span>
                                        <Link v-if="details.reported_user" :href="`/admin/users/${details.reported_user.id}`" class="view-account">
                                            Ver perfil ›
                                        </Link>
                                    </div>
                                    <div class="party-body">
                                        <div class="avatar avatar-user"></div>
                                        <div class="party-text">
                                            <strong>{{ details.reported_user?.name ?? 'Não especificado' }}</strong>
                                            <small>{{ userSubtitle(details.reported_user) }}</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="party-card">
                                    <div class="party-head">
                                        <span class="party-label">Denunciante</span>
                                    </div>
                                    <div class="party-body">
                                        <div class="avatar avatar-user"></div>
                                        <div class="party-text">
                                            <strong>{{ details.reporter?.name ?? 'Utilizador removido' }}</strong>
                                            <small>{{ userSubtitle(details.reporter) }}</small>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <h3 class="section-title">Descrição da denúncia</h3>
                            <p class="description-box">{{ details.description || 'Sem descrição adicional.' }}</p>

                            <div v-if="reportedStats" class="stats">
                                <div class="stat-card">
                                    <small>Reservas</small>
                                    <strong>{{ reportedStats.bookings }}</strong>
                                </div>
                                <div class="stat-card">
                                    <small>Avaliação</small>
                                    <strong>{{ reportedStats.rating }}</strong>
                                </div>
                                <div class="stat-card">
                                    <small>Anteriores</small>
                                    <strong>{{ reportedStats.previous }}</strong>
                                </div>
                            </div>

                            <label class="field-label" for="internal-note">Nota interna (opcional)</label>
                            <textarea
                                id="internal-note"
                                v-model="internalNote"
                                class="note-box"
                                rows="2"
                                maxlength="5000"
                                placeholder="Só visível para a equipa de administração..."
                                :disabled="busy"
                            ></textarea>

                            <!-- Formulário do aviso -->
                            <div v-if="activeAction === 'warning'" class="action-form">
                                <label class="field-label" for="warning-message">Mensagem de aviso ao utilizador denunciado</label>
                                <textarea
                                    id="warning-message"
                                    v-model="warningMessage"
                                    class="note-box"
                                    rows="3"
                                    maxlength="2000"
                                    placeholder="Escreve a mensagem que será enviada ao utilizador..."
                                    :disabled="busy"
                                ></textarea>
                            </div>

                            <p v-if="actionError && activeAction !== 'suspend'" class="form-message text-danger" role="alert">{{ actionError }}</p>
                            <p v-if="actionSuccess" class="form-message form-message--success" role="status">{{ actionSuccess }}</p>

                            <div class="actions">
                                <template v-if="activeAction === 'warning'">
                                    <button type="button" class="btn-outline" :disabled="busy" @click="activeAction = null">Cancelar</button>
                                    <button type="button" class="btn-solid" :disabled="busy || !warningMessage.trim()" @click="sendWarning(selectedReport)">
                                        {{ busy ? 'A enviar...' : 'Enviar aviso' }}
                                    </button>
                                </template>

                                <template v-else>
                                    <button
                                        type="button"
                                        class="btn-outline"
                                        :disabled="busy || selectedReport.status === 'archived'"
                                        @click="archiveReport(selectedReport)"
                                    >
                                        Arquivar
                                    </button>
                                    <button
                                        type="button"
                                        class="btn-outline"
                                        :disabled="busy || !details.reported_user"
                                        @click="openAction('warning')"
                                    >
                                        Enviar aviso
                                    </button>
                                    <button
                                        type="button"
                                        class="btn-solid btn-suspend"
                                        :disabled="busy || !canSuspend"
                                        @click="openAction('suspend')"
                                    >
                                        Suspender conta
                                    </button>
                                </template>
                            </div>
                        </template>
                    </template>
                    <p v-else class="state">Seleciona uma denúncia para ver os detalhes.</p>
                </section>
            </div>
        </main>

        <div
            v-if="activeAction === 'suspend' && selectedReport && details?.reported_user"
            class="suspend-modal-backdrop"
            role="presentation"
            tabindex="-1"
            @click.self="closeSuspendModal"
            @keydown.esc="closeSuspendModal"
        >
            <section class="suspend-modal" role="dialog" aria-modal="true" aria-labelledby="suspend-modal-title">
                <header class="suspend-modal-header">
                    <h2 id="suspend-modal-title">Suspender conta</h2>
                    <button
                        type="button"
                        class="suspend-modal-close"
                        aria-label="Fechar"
                        autofocus
                        :disabled="busy"
                        @click="closeSuspendModal"
                    >
                        <X :size="24" />
                    </button>
                </header>

                <form
                    class="suspend-modal-form"
                    @submit.prevent="suspendAccount(selectedReport, details.reported_user)"
                >
                    <div class="suspend-warning" role="note">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 3 2.8 20h18.4L12 3Z" />
                            <path d="M12 9v5m0 3h.01" />
                        </svg>
                        <div>
                            <strong>Esta ação é grave.</strong>
                            <p>O utilizador deixa de poder entrar na app e as reservas ativas são canceladas.</p>
                        </div>
                    </div>

                    <div class="suspend-user">
                        <div class="avatar avatar-user"></div>
                        <div class="party-text">
                            <strong>{{ details.reported_user.name }}</strong>
                            <small>{{ userSubtitle(details.reported_user) }}</small>
                        </div>
                    </div>

                    <fieldset class="suspend-duration">
                        <legend>Duração</legend>
                        <label class="duration-option" :class="{ selected: suspensionForm.duration_days === null }">
                            <input v-model="suspensionForm.duration_days" type="radio" :value="null" :disabled="busy" />
                            <span>Até nova ordem</span>
                        </label>
                        <label class="duration-option" :class="{ selected: suspensionForm.duration_days === 7 }">
                            <input v-model="suspensionForm.duration_days" type="radio" :value="7" :disabled="busy" />
                            <span>7 dias</span>
                        </label>
                        <label class="duration-option" :class="{ selected: suspensionForm.duration_days === 30 }">
                            <input v-model="suspensionForm.duration_days" type="radio" :value="30" :disabled="busy" />
                            <span>30 dias</span>
                        </label>
                    </fieldset>

                    <label class="suspend-field">
                        <span>Motivo (obrigatório)</span>
                        <select v-model="suspensionForm.reason" required :disabled="busy">
                            <option value="" disabled>Seleciona um motivo</option>
                            <option v-for="reason in suspensionReasons" :key="reason" :value="reason">{{ reason }}</option>
                        </select>
                    </label>

                    <label class="suspend-field">
                        <span>Mensagem para o utilizador</span>
                        <textarea
                            v-model="suspensionForm.message"
                            required
                            maxlength="2000"
                            rows="2"
                            placeholder="Enviada por email com o motivo da suspensão..."
                            :disabled="busy"
                        ></textarea>
                    </label>

                    <label class="suspend-notify">
                        <input v-model="suspensionForm.notify_reporter" type="checkbox" :disabled="busy" />
                        <span>Avisar também o denunciante</span>
                    </label>

                    <p v-if="actionError" class="suspend-error" role="alert">{{ actionError }}</p>

                    <footer class="suspend-modal-footer">
                        <button type="button" class="btn-outline" :disabled="busy" @click="closeSuspendModal">Cancelar</button>
                        <button type="submit" class="btn-solid" :disabled="busy || !canSubmitSuspension">
                            {{ busy ? 'A suspender...' : 'Suspender conta' }}
                        </button>
                    </footer>
                </form>
            </section>
        </div>
    </div>
</template>

<style scoped>
.admin-main {
    flex: 1;
    min-width: 0;
    padding: 30px 28px 24px;
    color: #2e1d14;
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
    object-fit: cover;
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

/* ---------- Separadores e pesquisa ---------- */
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

/* ---------- Lista ---------- */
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
    border-color: #2e1d14;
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

.week-card {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin-top: 16px;
    padding: 16px 18px;
    border: 1.5px dashed #f3a57a;
    border-radius: 14px;
}

.week-card small {
    font-size: 0.72rem;
    font-weight: 700;
}

.week-card strong {
    font-size: 1.9rem;
    line-height: 1.1;
}

/* ---------- Detalhe ---------- */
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
    border: 1.5px solid #c2410c;
    border-radius: 999px;
    padding: 5px 20px;
    font-size: 0.72rem;
    font-weight: 700;
    color: #c2410c;
}

.status-pill--in_progress {
    border-color: #a16207;
    color: #a16207;
}

.status-pill--closed {
    border-color: #15803d;
    color: #15803d;
}

.status-pill--archived {
    border-color: #6b7280;
    color: #6b7280;
}

.dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background-color: currentColor;
}

.section-title {
    margin: 16px 0 8px;
    font-size: 0.95rem;
    font-weight: 700;
}

.parties {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.party-card {
    border: 1.5px solid #f3b78a;
    border-radius: 12px;
    padding: 8px 12px 10px;
}

.party-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    min-height: 16px;
}

.party-label {
    font-size: 0.58rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #5b4638;
}

.view-account {
    display: inline-block;
    background: none;
    border: 0;
    padding: 0;
    color: #c2410c;
    font-size: 0.65rem;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
}

.view-account:hover {
    text-decoration: underline;
}

.party-body {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 4px;
}

.party-text {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.party-text strong {
    font-size: 0.8rem;
    font-weight: 700;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.party-text small {
    font-size: 0.62rem;
    color: #5b4638;
}

.description-box {
    margin: 0;
    padding: 10px 14px;
    border: 1.5px solid #f3b78a;
    border-radius: 10px;
    font-size: 0.75rem;
    line-height: 1.5;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
    margin-top: 12px;
}

.stat-card {
    display: flex;
    flex-direction: column;
    padding: 8px 12px;
    border: 1.5px solid #f3b78a;
    border-radius: 10px;
}

.stat-card small {
    font-size: 0.62rem;
    color: #5b4638;
}

.stat-card strong {
    font-size: 1.05rem;
    font-weight: 700;
}

.field-label {
    display: block;
    font-size: 0.7rem;
    font-weight: 700;
    margin: 18px 0 8px;
}

.note-box {
    width: 100%;
    resize: none;
    background-color: #fffaf5;
    border: 1.5px solid #f3b78a;
    border-radius: 8px;
    padding: 10px 12px;
    font-size: 0.75rem;
    color: #2e1d14;
}

.note-box::placeholder {
    color: #8a7a6c;
}

.note-box:disabled {
    opacity: 0.6;
}

.action-form .field-label:first-child {
    margin-top: 14px;
}

.form-message {
    margin: 12px 0 0;
    font-size: 0.72rem;
}

.form-message--success {
    color: #15803d;
}

.actions {
    display: flex;
    justify-content: flex-start;
    gap: 10px;
    margin-top: 20px;
}

.btn-suspend {
    margin-left: auto;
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

.btn-outline:disabled,
.btn-solid:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

button:focus-visible,
textarea:focus-visible,
select:focus-visible {
    outline: 2px solid #2e1d14;
    outline-offset: 2px;
}

.suspend-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1050;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 18px;
    background: rgb(46 29 20 / 48%);
}

.suspend-modal {
    width: min(100%, 386px);
    max-height: min(92vh, 720px);
    overflow-y: auto;
    border: 1.5px solid #f3b78a;
    border-radius: 18px;
    background: #fffaf5;
    box-shadow: 0 18px 55px rgb(46 29 20 / 20%);
}

.suspend-modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px 18px 10px;
    border-bottom: 1px solid #f3a57a;
}

.suspend-modal-header h2 {
    margin: 0;
    font-size: 1.1rem;
    font-weight: 700;
}

.suspend-modal-close {
    display: inline-flex;
    width: 30px;
    height: 30px;
    align-items: center;
    justify-content: center;
    border: 0;
    background: transparent;
    color: #2e1d14;
    cursor: pointer;
}

.suspend-modal-close:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

.suspend-modal-form {
    padding: 11px 18px 0;
}

.suspend-warning {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 9px 10px;
    border: 1.5px solid #c2410c;
    border-radius: 10px;
    color: #2e1d14;
}

.suspend-warning svg {
    width: 30px;
    height: 30px;
    flex: 0 0 30px;
    fill: none;
    stroke: #c2410c;
    stroke-linecap: round;
    stroke-linejoin: round;
    stroke-width: 1.5;
}

.suspend-warning strong {
    display: block;
    font-size: 0.67rem;
}

.suspend-warning p {
    margin: 3px 0 0;
    color: #7a6657;
    font-size: 0.58rem;
    line-height: 1.4;
}

.suspend-user {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 13px 0 16px;
}

.suspend-duration {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 7px;
    min-width: 0;
    margin: 0 0 13px;
    padding: 0;
    border: 0;
}

.suspend-duration legend {
    width: 100%;
    margin-bottom: 5px;
    font-size: 0.62rem;
}

.duration-option {
    display: flex;
    min-height: 29px;
    align-items: center;
    gap: 6px;
    padding: 4px 7px;
    border: 1px solid #f3a57a;
    border-radius: 9px;
    cursor: pointer;
}

.duration-option input,
.suspend-notify input {
    width: 14px;
    height: 14px;
    flex: 0 0 14px;
    margin: 0;
    accent-color: #c2410c;
}

.duration-option span {
    font-size: 0.58rem;
    white-space: nowrap;
}

.duration-option.selected {
    border-color: #c2410c;
}

.suspend-field {
    display: block;
    margin: 0 0 11px;
}

.suspend-field > span {
    display: block;
    margin-bottom: 5px;
    font-size: 0.62rem;
}

.suspend-field select,
.suspend-field textarea {
    width: 100%;
    border: 1px solid #f3a57a;
    border-radius: 8px;
    background: #fff;
    color: #2e1d14;
    font: inherit;
    font-size: 0.62rem;
}

.suspend-field select {
    height: 33px;
    padding: 0 10px;
}

.suspend-field textarea {
    min-height: 53px;
    padding: 9px 10px;
    resize: vertical;
}

.suspend-field textarea::placeholder {
    color: #9a8777;
}

.suspend-field select:disabled,
.suspend-field textarea:disabled {
    opacity: 0.6;
}

.suspend-notify {
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 0 0 11px;
    font-size: 0.62rem;
    cursor: pointer;
}

.suspend-error {
    margin: 0 0 10px;
    color: #b42318;
    font-size: 0.68rem;
}

.suspend-modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    margin: 0 -18px;
    padding: 12px 18px;
    border-top: 1px solid #f3a57a;
}

.suspend-modal-footer .btn-outline,
.suspend-modal-footer .btn-solid {
    padding: 8px 18px;
    font-size: 0.7rem;
}

.suspend-modal-footer .btn-solid {
    padding-right: 20px;
    padding-left: 20px;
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

    .search-field {
        max-width: none;
        width: 100%;
    }

    .content {
        grid-template-columns: minmax(0, 1fr);
    }

    .detail {
        padding: 16px;
    }

    .actions {
        flex-wrap: wrap;
    }
}

@media (max-width: 767px) {
    .parties,
    .stats {
        grid-template-columns: minmax(0, 1fr);
    }

    .suspend-modal {
        max-height: 94vh;
    }
}
</style>