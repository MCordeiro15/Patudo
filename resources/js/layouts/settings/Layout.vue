<!-- Layout Vue: Layout.vue -->
<!-- Vue layout: Layout.vue -->
<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { LogOut } from '@lucide/vue';
import { computed } from 'vue';
import logoPatudo from '@/../../assets/logoPatudo.svg';
import AdminNavigationMenu from '@/components/AdminNavigationMenu.vue';
import HeaderNotificationsChat from '@/components/HeaderNotificationsChat.vue';

const page = usePage<{
    auth: {
        isAdmin: boolean;
        user: { is_petsitter?: boolean } | null;
    };
}>();

const showOwnerNavigation = computed(
    () => !page.props.auth.user?.is_petsitter || page.props.auth.isAdmin,
);
</script>

<template>
    <main class="min-vh-100 py-4 patudo-page patudo-page-shell">
        <div class="container">
            <nav
                class="navbar navbar-expand-lg bg-white border border-primary rounded-4 px-3 px-md-4"
            >
                <Link
                    class="navbar-brand fw-bold fs-3 d-flex align-items-center gap-2"
                    href="/"
                >
                    <img
                        :src="logoPatudo"
                        alt="Patudo"
                        width="70"
                        height="70"
                    />
                    <span>Patudo</span>
                </Link>

                <div class="nav nav-pills border rounded-pill p-1 mx-auto">
                    <Link
                        v-if="showOwnerNavigation"
                        class="nav-link active rounded-pill px-4"
                        href="/"
                    >
                        Início
                    </Link>
                    <Link
                        class="nav-link text-dark rounded-pill px-4"
                        href="/orders"
                    >
                        Pedidos
                    </Link>
                    <Link
                        v-if="showOwnerNavigation"
                        class="nav-link text-dark rounded-pill px-4"
                        href="/favorites"
                    >
                        Favoritos
                    </Link>
                    <Link
                        class="nav-link text-dark rounded-pill px-4"
                        href="/reservations"
                    >
                        Reservas
                    </Link>
                    <AdminNavigationMenu />
                </div>

                <div class="d-flex align-items-center gap-3">
                    <HeaderNotificationsChat />
                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        class="btn btn-outline-danger rounded-pill d-flex align-items-center gap-2 px-3"
                    >
                        <LogOut :size="16" />
                        <span>Sair</span>
                    </Link>
                </div>
            </nav>

            <header class="py-4 py-md-5 text-center">
                <h1 class="h2 fw-bold mb-2">Definições da conta</h1>
                <p class="text-secondary mb-0">
                    Gere os teus dados pessoais, email e segurança.
                </p>
            </header>

            <section
                class="card bg-white border border-primary rounded-4 p-3 p-md-4"
            >
                <div class="account-settings-content mt-4">
                    <slot />
                </div>
            </section>
        </div>
    </main>
</template>

<style scoped>
.account-settings-content {
    width: 100%;
    max-width: 48rem;
    margin-inline: auto;
}

</style>
