<!-- Página de perfil do utilizador. Mostra e permite editar informações pessoais. -->
<!-- User profile page. Shows and allows editing personal information. -->
<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { KeyRound, ShieldCheck, UserRound } from '@lucide/vue';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import DeleteUser from '@/components/DeleteUser.vue';
import InputError from '@/components/InputError.vue';
import type { Props as ManagePasskeysProps } from '@/components/ManagePasskeys.vue';
import ManagePasskeys from '@/components/ManagePasskeys.vue';
import type { Props as ManageTwoFactorProps } from '@/components/ManageTwoFactor.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit as editSecurity } from '@/routes/security';
import { send } from '@/routes/verification';

const page = usePage();
const user = computed(() => page.props.auth.user!);

type Props = {
    passwordRules: string;
    passwordConfirmationRequired: boolean;
} & ManagePasskeysProps &
    ManageTwoFactorProps;

const props = defineProps<Props>();
</script>

<template>
    <Head title="Editar perfil" />

    <h1 class="sr-only">Editar perfil e definições da conta</h1>

    <div class="profile-settings-page">
        <section class="settings-card">
            <header class="settings-card-heading">
                <span class="settings-card-icon" aria-hidden="true">
                    <UserRound :size="22" />
                </span>
                <div>
                    <h2 class="settings-card-title">Perfil</h2>
                    <p class="settings-card-description">
                        Atualiza o teu nome e endereço de email.
                    </p>
                </div>
            </header>

            <Form
                v-bind="ProfileController.update.form()"
                class="settings-form"
                v-slot="{ errors, processing }"
            >
                <div class="settings-field">
                    <Label for="name">Nome</Label>
                    <Input
                        id="name"
                        class="settings-input"
                        name="name"
                        :default-value="user.name"
                        required
                        autocomplete="name"
                        placeholder="Nome completo"
                    />
                    <InputError :message="errors.name" />
                </div>

                <div class="settings-field">
                    <Label for="email">Endereço de email</Label>
                    <Input
                        id="email"
                        type="email"
                        class="settings-input"
                        name="email"
                        :default-value="user.email"
                        required
                        autocomplete="username"
                        placeholder="Endereço de email"
                    />
                    <InputError :message="errors.email" />
                </div>

                <div
                    v-if="page.props.mustVerifyEmail && !user.email_verified_at"
                    class="email-verification-note"
                >
                    <p class="mb-1">
                        O teu endereço de email ainda não foi verificado.
                        <Link
                            :href="send()"
                            as="button"
                            class="verification-link"
                        >
                            Clica aqui para voltar a enviar o email de
                            verificação.
                        </Link>
                    </p>

                    <div
                        v-if="page.props.status === 'verification-link-sent'"
                        class="verification-success"
                    >
                        Foi enviado um novo link de verificação para o teu
                        email.
                    </div>
                </div>

                <div class="settings-form-actions">
                    <button
                        type="submit"
                        class="btn btn-primary"
                        :disabled="processing"
                        data-test="update-profile-button"
                    >
                        Guardar
                    </button>
                </div>
            </Form>
        </section>

        <section class="settings-card">
            <header class="settings-card-heading">
                <span class="settings-card-icon" aria-hidden="true">
                    <KeyRound :size="22" />
                </span>
                <div>
                    <h2 class="settings-card-title">Alterar password</h2>
                    <p class="settings-card-description">
                        Usa uma password longa e única para manter a tua conta
                        segura.
                    </p>
                </div>
            </header>

            <Form
                v-bind="SecurityController.update.form()"
                :options="{ preserveScroll: true }"
                reset-on-success
                :reset-on-error="[
                    'password',
                    'password_confirmation',
                    'current_password',
                ]"
                class="settings-form"
                v-slot="{ errors, processing }"
            >
                <div class="settings-field">
                    <Label for="current_password">Password atual</Label>
                    <PasswordInput
                        id="current_password"
                        name="current_password"
                        class="settings-input"
                        autocomplete="current-password"
                        placeholder="Password atual"
                    />
                    <InputError :message="errors.current_password" />
                </div>

                <div class="settings-field">
                    <Label for="password">Nova password</Label>
                    <PasswordInput
                        id="password"
                        name="password"
                        class="settings-input"
                        autocomplete="new-password"
                        placeholder="Nova password"
                        :passwordrules="props.passwordRules"
                    />
                    <InputError :message="errors.password" />
                </div>

                <div class="settings-field">
                    <Label for="password_confirmation"
                        >Confirmar password</Label
                    >
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        class="settings-input"
                        autocomplete="new-password"
                        placeholder="Confirmar password"
                        :passwordrules="props.passwordRules"
                    />
                    <InputError :message="errors.password_confirmation" />
                </div>

                <div class="settings-form-actions">
                    <button
                        type="submit"
                        class="btn btn-primary"
                        :disabled="processing"
                        data-test="update-password-button"
                    >
                        Guardar password
                    </button>
                </div>
            </Form>
        </section>

        <section
            v-if="
                props.passwordConfirmationRequired ||
                props.canManageTwoFactor ||
                props.canManagePasskeys
            "
            class="settings-card settings-security-card"
        >
            <header class="settings-card-heading">
                <span class="settings-card-icon" aria-hidden="true">
                    <ShieldCheck :size="22" />
                </span>
                <div>
                    <h2 class="settings-card-title">Segurança da conta</h2>
                    <p class="settings-card-description">
                        Gere as opções de autenticação e proteção da tua conta.
                    </p>
                </div>
            </header>

            <div class="settings-security-options">
                <div
                    v-if="props.passwordConfirmationRequired"
                    class="password-confirmation-note"
                >
                    <p>
                        Confirma a tua password para gerir métodos adicionais de
                        autenticação.
                    </p>
                    <Link :href="editSecurity()" class="btn btn-primary">
                        Confirmar password
                    </Link>
                </div>

                <ManageTwoFactor
                    :canManageTwoFactor="props.canManageTwoFactor"
                    :requiresConfirmation="props.requiresConfirmation"
                    :twoFactorEnabled="props.twoFactorEnabled"
                />

                <ManagePasskeys
                    :canManagePasskeys="props.canManagePasskeys"
                    :passkeys="props.passkeys"
                />
            </div>
        </section>

        <section class="settings-card settings-danger-card">
            <DeleteUser />
        </section>
    </div>
</template>

<style scoped>
.profile-settings-page {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.25rem;
}

.profile-settings-page :deep(.btn) {
    border-radius: 9999px;
}

.settings-card {
    padding: clamp(1.25rem, 3vw, 2rem);
    border: 1px solid #f0d7c3;
    border-radius: 1.25rem;
    background: linear-gradient(145deg, #fffdfa 0%, #fff8f1 100%);
    box-shadow: 0 0.5rem 1.5rem rgb(91 48 23 / 5%);
}

.settings-card-heading {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.settings-card-icon {
    display: grid;
    width: 2.75rem;
    height: 2.75rem;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid #f2d5be;
    border-radius: 0.9rem;
    background: #fff0e3;
    color: #c2410c;
}

.settings-card-title {
    margin: 0 0 0.25rem;
    color: #2e1d14;
    font-size: 1.25rem;
    font-weight: 700;
}

.settings-card-description {
    margin: 0;
    color: #7a6657;
    font-size: 0.9rem;
    line-height: 1.6;
}

.settings-form {
    display: grid;
    gap: 1.25rem;
}

.settings-field {
    display: grid;
    gap: 0.5rem;
}

.settings-field :deep(label) {
    color: #3a291f;
    font-size: 0.9rem;
    font-weight: 600;
}

.settings-field :deep(input) {
    min-height: 2.8rem;
    border-color: #e7d9ce;
    border-radius: 0.75rem;
    background-color: #fff;
}

.settings-field :deep(input:focus) {
    border-color: #c2410c;
    box-shadow: 0 0 0 0.2rem rgb(194 65 12 / 15%);
}

.email-verification-note,
.password-confirmation-note {
    padding: 1rem 1.1rem;
    border: 1px solid #f0d7c3;
    border-radius: 0.9rem;
    background: #fff5eb;
    color: #6b5344;
    font-size: 0.875rem;
    line-height: 1.6;
}

.verification-link {
    color: #a63b0b;
    font-weight: 600;
    text-decoration: underline;
    text-underline-offset: 0.2em;
}

.verification-success {
    margin-top: 0.5rem;
    color: #4f6f52;
    font-weight: 600;
}

.settings-form-actions {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding-top: 0.25rem;
}

.settings-security-options {
    display: grid;
    gap: 1.5rem;
}

.password-confirmation-note {
    display: grid;
    align-content: space-between;
    justify-items: start;
    gap: 0.75rem;
}

.password-confirmation-note .btn {
    align-self: start;
}

.password-confirmation-note p {
    margin: 0;
}

@media (min-width: 992px) {
    .settings-security-card,
    .settings-danger-card {
        display: flex;
        flex-direction: column;
    }

    .settings-security-card .settings-card-heading,
    .settings-danger-card :deep(.settings-card-heading) {
        min-height: 5rem;
    }

    .settings-security-options {
        display: flex;
        flex-direction: column;
        flex: 1;
    }

    .settings-danger-card :deep(.delete-account-content) {
        display: flex;
        flex: 1;
        flex-direction: column;
    }

    .password-confirmation-note,
    .settings-danger-card :deep(.password-confirmation-note) {
        flex: 1;
    }
}

.settings-danger-card :deep(.delete-account-content) {
    display: grid;
    gap: 1.5rem;
}

.settings-danger-card :deep(.settings-card-heading) {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    margin-bottom: 0;
}

.settings-danger-card :deep(.settings-card-icon) {
    display: grid;
    width: 2.75rem;
    height: 2.75rem;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid #f2d5be;
    border-radius: 0.9rem;
    background: #fff0e3;
    color: #c2410c;
}

.settings-danger-card :deep(.settings-card-title) {
    margin: 0 0 0.25rem;
    color: #2e1d14;
    font-size: 1.25rem;
    font-weight: 700;
}

.settings-danger-card :deep(.settings-card-description) {
    margin: 0;
    color: #7a6657;
    font-size: 0.9rem;
    line-height: 1.6;
}

.settings-danger-card :deep(.password-confirmation-note) {
    display: grid;
    align-content: space-between;
    justify-items: start;
    gap: 0.75rem;
    padding: 1rem 1.1rem;
    border: 1px solid #f0d7c3;
    border-radius: 0.9rem;
    background: #fff5eb;
    color: #6b5344;
    font-size: 0.875rem;
    line-height: 1.6;
}

.settings-danger-card :deep(.password-confirmation-note p) {
    margin: 0;
}

.settings-danger-card :deep(.password-confirmation-note .btn) {
    align-self: start;
}

@media (max-width: 575.98px) {
    .settings-card-heading {
        gap: 0.75rem;
    }

    .settings-card-icon {
        width: 2.5rem;
        height: 2.5rem;
    }

    .settings-danger-card :deep(.settings-card-icon) {
        width: 2.5rem;
        height: 2.5rem;
    }

    .settings-danger-card :deep(.settings-card-heading) {
        gap: 0.75rem;
    }
}

@media (min-width: 992px) {
    .profile-settings-page {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>
