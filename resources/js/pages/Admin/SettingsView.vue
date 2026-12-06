<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import AdminSidebar from '@/components/AdminSidebar.vue';
import AdminPageHeader from '@/components/AdminPageHeader.vue';
import { useAdminPage } from '@/composables/useAdminPage';

interface AdminSettingsProps {
    email?: string;
    notify_new_reports?: boolean;
    notify_new_verifications?: boolean;
    weeklySummaryEnabled?: boolean;
}

const props = defineProps<{
    settings?: AdminSettingsProps;
}>();

const inertiaPage = usePage();

const { navigation, adminName, adminAvatar, logout } = useAdminPage('/admin/settings');

const authUser = computed(
    () => (inertiaPage.props as { auth?: { user?: { email?: string } } }).auth?.user,
);

const initialState = {
    email: props.settings?.email ?? authUser.value?.email ?? 'admin@patudo.pt',
    notifyNewReports: props.settings?.notify_new_reports ?? true,
    notifyNewVerifications: props.settings?.notify_new_verifications ?? true,
    weeklySummary: props.settings?.weeklySummaryEnabled ?? false,
};

const form = reactive({ ...initialState });
const isSaving = ref(false);
const feedbackMessage = ref<string | null>(null);

const showPasswordModal = ref(false);
const passwordForm = reactive({
    current_password: '',
    password: '',
    password_confirmation: '',
});

function cancelChanges() {
    form.email = initialState.email;
    form.notifyNewReports = initialState.notifyNewReports;
    form.notifyNewVerifications = initialState.notifyNewVerifications;
    form.weeklySummary = initialState.weeklySummary;
    feedbackMessage.value = null;
}

function saveChanges() {
    isSaving.value = true;
    feedbackMessage.value = null;

    router.patch(
        '/admin/settings',
        {
            notify_new_reports: form.notifyNewReports,
            notify_new_verifications: form.notifyNewVerifications,
            weekly_summary_enabled: form.weeklySummary,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                initialState.notifyNewReports = form.notifyNewReports;
                initialState.notifyNewVerifications = form.notifyNewVerifications;
                initialState.weeklySummary = form.weeklySummary;
                feedbackMessage.value = 'Alterações guardadas.';
            },
            onFinish: () => {
                isSaving.value = false;
            },
        },
    );
}

function logoutOtherSessions() {
    router.post('/logout-other-sessions', {}, { preserveScroll: true });
}

function submitPassword(e: Event) {
    e.preventDefault();
    router.put('/user/password', { ...passwordForm }, {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.current_password = '';
            passwordForm.password = '';
            passwordForm.password_confirmation = '';
            showPasswordModal.value = false;
        },
    });
}

</script>

<template>
    <Head title="Definições" />

    <div class="patudo-page-shell patudo-admin-shell">
        <AdminSidebar :items="navigation" active-href="/admin/settings" :on-logout="logout" />

        <main class="admin-main patudo-content settings-main">
            <div>
                <AdminPageHeader
                    title="Definições"
                    subtitle="Configurações da plataforma"
                    :admin-name="adminName"
                    :admin-avatar="adminAvatar"
                />

                <div
                    v-if="feedbackMessage"
                    class="alert py-2 px-3 small mb-4"
                    style="max-width: 470px; border-color: var(--patudo-terracota); background-color: #ffffff; color: var(--patudo-castanhoDark);"
                    role="status"
                >
                    {{ feedbackMessage }}
                </div>

                <div class="d-flex flex-column gap-4" style="max-width: 470px;">
                    <section class="card p-4" aria-labelledby="account-title">
                        <h2 id="account-title" class="fw-bold mb-3" style="font-size: 1rem; color: var(--patudo-castanhoDark);">
                            A minha conta
                        </h2>

                        <div class="mb-3">
                            <div style="font-size: 0.72rem; color: var(--patudo-castanhoMid);">Email</div>
                            <div class="fw-bold" style="font-size: 0.85rem; color: var(--patudo-castanhoDark);">
                                {{ form.email }}
                            </div>
                        </div>

                        <div class="d-flex align-items-end justify-content-between gap-3 flex-wrap pt-1">
                            <button
                                type="button"
                                class="btn btn-outline-secondary"
                                @click="showPasswordModal = true"
                            >
                                Alterar palavra-passe
                            </button>

                            <button
                                type="button"
                                class="btn btn-link p-0 fw-bold text-decoration-none"
                                style="font-size: 0.8rem; color: var(--patudo-vermelho);"
                                @click="logoutOtherSessions"
                            >
                                Terminar sessões
                            </button>
                        </div>
                    </section>

                    <section class="card p-4" aria-labelledby="notifications-title">
                        <h2 id="notifications-title" class="fw-bold mb-3" style="font-size: 1rem; color: var(--patudo-castanhoDark);">
                            Notificações do administrador
                        </h2>

                        <div class="d-flex flex-column gap-3">
                            <div class="d-flex align-items-center justify-content-between gap-3">
                                <label for="notif-reports" class="mb-0" style="font-size: 0.85rem; color: var(--patudo-castanhoDark); cursor: pointer;">
                                    Novas denúncias por email
                                </label>
                                <div class="form-check form-switch m-0">
                                    <input
                                        id="notif-reports"
                                        v-model="form.notifyNewReports"
                                        class="form-check-input patudo-switch-input"
                                        type="checkbox"
                                        role="switch"
                                    />
                                </div>
                            </div>

                            <div class="d-flex align-items-center justify-content-between gap-3">
                                <label for="notif-verifications" class="mb-0" style="font-size: 0.85rem; color: var(--patudo-castanhoDark); cursor: pointer;">
                                    Novos pedidos de verificação
                                </label>
                                <div class="form-check form-switch m-0">
                                    <input
                                        id="notif-verifications"
                                        v-model="form.notifyNewVerifications"
                                        class="form-check-input patudo-switch-input"
                                        type="checkbox"
                                        role="switch"
                                    />
                                </div>
                            </div>

                            <div class="d-flex align-items-center justify-content-between gap-3">
                                <label for="notif-weekly" class="mb-0" style="font-size: 0.85rem; color: var(--patudo-castanhoDark); cursor: pointer;">
                                    Resumo semanal
                                </label>
                                <div class="form-check form-switch m-0">
                                    <input
                                        id="notif-weekly"
                                        v-model="form.weeklySummary"
                                        class="form-check-input patudo-switch-input"
                                        type="checkbox"
                                        role="switch"
                                    />
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            <footer class="d-flex justify-content-end align-items-center gap-3 pt-4 mt-4">
                <button
                    type="button"
                    class="btn btn-outline-danger-secondary"
                    :disabled="isSaving"
                    @click="cancelChanges"
                >
                    Cancelar
                </button>

                <button
                    type="button"
                    class="btn btn-primary"
                    :disabled="isSaving"
                    @click="saveChanges"
                >
                    {{ isSaving ? 'A guardar...' : 'Guardar alterações' }}
                </button>
            </footer>
        </main>

        <div
            v-if="showPasswordModal"
            class="modal fade show d-block"
            style="background-color: rgba(46, 29, 20, 0.35);"
            tabindex="-1"
            role="dialog"
            aria-modal="true"
        >
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content p-4">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="fw-bold mb-0" style="font-size: 1rem; color: var(--patudo-castanhoDark);">
                            Alterar palavra-passe
                        </h2>
                        <button
                            type="button"
                            class="btn-close"
                            aria-label="Fechar"
                            @click="showPasswordModal = false"
                        ></button>
                    </div>

                    <form class="d-flex flex-column gap-3" @submit.prevent="submitPassword">
                        <div>
                            <label class="form-label small fw-semibold">Palavra-passe atual</label>
                            <input v-model="passwordForm.current_password" type="password" class="form-control" required />
                        </div>
                        <div>
                            <label class="form-label small fw-semibold">Nova palavra-passe</label>
                            <input v-model="passwordForm.password" type="password" class="form-control" required />
                        </div>
                        <div>
                            <label class="form-label small fw-semibold">Confirmar nova palavra-passe</label>
                            <input v-model="passwordForm.password_confirmation" type="password" class="form-control" required />
                        </div>

                        <div class="d-flex justify-content-end gap-2 pt-2">
                            <button type="button" class="btn btn-outline-danger-secondary" @click="showPasswordModal = false">
                                Cancelar
                            </button>
                            <button type="submit" class="btn btn-primary">
                                Guardar
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.settings-main {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.card {
    border: 2px solid var(--patudo-terracota, #c2410c);
    border-radius: 22px;
    background: #fffaf3;
}

.patudo-switch-input {
    --bs-form-switch-bg: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='-4 -4 8 8'%3e%3ccircle r='3' fill='%23f97316'/%3e%3c/svg%3e");
    width: 2.6rem;
    height: 1.35rem;
    cursor: pointer;
    border-color: var(--patudo-laranjaVivo);
    background-color: #ffffff;
}

.patudo-switch-input:checked {
    --bs-form-switch-bg: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='-4 -4 8 8'%3e%3ccircle r='3' fill='%23ffffff'/%3e%3c/svg%3e");
    background-color: var(--patudo-terracota);
    border-color: var(--patudo-terracota);
}

.patudo-switch-input:focus,
.patudo-switch-input:active {
    box-shadow: 0 0 0 0.2rem rgba(194, 65, 12, 0.2);
    border-color: var(--patudo-terracota);
}

</style>
