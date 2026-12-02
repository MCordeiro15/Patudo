<!-- Página de perfil do utilizador. Mostra e permite editar informações pessoais. -->
<!-- User profile page. Shows and allows editing personal information. -->
<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import DeleteUser from '@/components/DeleteUser.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import type { Props as ManagePasskeysProps } from '@/components/ManagePasskeys.vue';
import ManagePasskeys from '@/components/ManagePasskeys.vue';
import type { Props as ManageTwoFactorProps } from '@/components/ManageTwoFactor.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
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

    <div class="flex flex-col space-y-8">
        <section class="space-y-6">
            <Heading
                variant="small"
                title="Perfil"
                description="Atualiza o teu nome e endereço de email"
            />

            <Form
                v-bind="ProfileController.update.form()"
                class="space-y-6"
                v-slot="{ errors, processing }"
            >
                <div class="grid gap-2">
                    <Label for="name">Nome</Label>
                    <Input
                        id="name"
                        class="mt-1 block w-full"
                        name="name"
                        :default-value="user.name"
                        required
                        autocomplete="name"
                        placeholder="Nome completo"
                    />
                    <InputError class="mt-2" :message="errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label for="email">Endereço de email</Label>
                    <Input
                        id="email"
                        type="email"
                        class="mt-1 block w-full"
                        name="email"
                        :default-value="user.email"
                        required
                        autocomplete="username"
                        placeholder="Endereço de email"
                    />
                    <InputError class="mt-2" :message="errors.email" />
                </div>

                <div v-if="page.props.mustVerifyEmail && !user.email_verified_at">
                    <p class="-mt-4 text-sm text-muted-foreground">
                        O teu endereço de email ainda não foi verificado.
                        <Link
                            :href="send()"
                            as="button"
                            class="text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500"
                        >
                            Clica aqui para voltar a enviar o email de verificação.
                        </Link>
                    </p>

                    <div
                        v-if="page.props.status === 'verification-link-sent'"
                        class="mt-2 text-sm font-medium text-green-600"
                    >
                        Foi enviado um novo link de verificação para o teu email.
                    </div>
                </div>

                <div class="flex items-center gap-4">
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

        <section class="space-y-6 border-t border-border pt-6">
            <Heading
                variant="small"
                title="Segurança"
                description="Altera a tua password e gere os métodos de autenticação"
            />

            <Form
                v-bind="SecurityController.update.form()"
                :options="{ preserveScroll: true }"
                reset-on-success
                :reset-on-error="['password', 'password_confirmation', 'current_password']"
                class="space-y-6"
                v-slot="{ errors, processing }"
            >
                <Heading
                    variant="small"
                    title="Alterar password"
                    description="Usa uma password longa e única para manter a tua conta segura"
                />

                <div class="grid gap-2">
                    <Label for="current_password">Password atual</Label>
                    <PasswordInput
                        id="current_password"
                        name="current_password"
                        class="mt-1 block w-full"
                        autocomplete="current-password"
                        placeholder="Password atual"
                    />
                    <InputError :message="errors.current_password" />
                </div>

                <div class="grid gap-2">
                    <Label for="password">Nova password</Label>
                    <PasswordInput
                        id="password"
                        name="password"
                        class="mt-1 block w-full"
                        autocomplete="new-password"
                        placeholder="Nova password"
                        :passwordrules="props.passwordRules"
                    />
                    <InputError :message="errors.password" />
                </div>

                <div class="grid gap-2">
                    <Label for="password_confirmation">Confirmar password</Label>
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        class="mt-1 block w-full"
                        autocomplete="new-password"
                        placeholder="Confirmar password"
                        :passwordrules="props.passwordRules"
                    />
                    <InputError :message="errors.password_confirmation" />
                </div>

                <div class="flex items-center gap-4">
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

            <div
                v-if="props.passwordConfirmationRequired"
                class="rounded-lg border border-border p-4 text-sm text-muted-foreground"
            >
                Confirma a tua password para gerir métodos adicionais de autenticação.
                <Link :href="editSecurity()" class="ml-1 underline">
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
        </section>

        <section class="border-t border-border pt-6">
            <DeleteUser />
        </section>
    </div>
</template>
