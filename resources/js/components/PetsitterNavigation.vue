<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { LogOut } from '@lucide/vue';
import { computed } from 'vue';
import logoPatudo from '@/../../assets/logoPatudo.svg';
import AdminNavigationMenu from '@/components/AdminNavigationMenu.vue';
import HeaderNotificationsChat from '@/components/HeaderNotificationsChat.vue';

type NavigationPage = 'home' | 'orders' | 'favorites' | 'reservations';

const props = withDefaults(
    defineProps<{
        active?: NavigationPage | null;
        showOwnerNavigation?: boolean;
        showLogout?: boolean;
        largeBrand?: boolean;
    }>(),
    {
        active: 'home',
        showOwnerNavigation: true,
        showLogout: true,
        largeBrand: false,
    },
);

const navigationItems: {
    id: NavigationPage;
    label: string;
    href: string;
    ownerOnly?: boolean;
}[] = [
    { id: 'home', label: 'Início', href: '/', ownerOnly: true },
    { id: 'orders', label: 'Pedidos', href: '/orders' },
    {
        id: 'favorites',
        label: 'Favoritos',
        href: '/favorites',
        ownerOnly: true,
    },
    { id: 'reservations', label: 'Reservas', href: '/reservations' },
];

const visibleItems = computed(() =>
    navigationItems.filter(
        ({ ownerOnly }) => !ownerOnly || props.showOwnerNavigation,
    ),
);
</script>

<template>
    <nav
        class="navbar navbar-expand-lg bg-white border border-primary rounded-4 px-3 px-md-4"
    >
        <a
            :class="[
                'navbar-brand d-flex align-items-center gap-2',
                largeBrand
                    ? 'fw-bolder fs-2 text-decoration-none text-body m-0'
                    : 'fw-bold fs-3',
            ]"
            href="/"
        >
            <img :src="logoPatudo" alt="Patudo" width="70" height="70" />
            <span>Patudo</span>
        </a>

        <div class="nav nav-pills border rounded-pill p-1 mx-auto">
            <a
                v-for="item in visibleItems"
                :key="item.id"
                :href="item.href"
                :class="[
                    'nav-link rounded-pill px-4',
                    item.id === active ? 'active' : 'text-dark',
                ]"
                :aria-current="item.id === active ? 'page' : undefined"
            >
                {{ item.label }}
            </a>
            <AdminNavigationMenu />
        </div>

        <div class="d-flex align-items-center gap-3">
            <HeaderNotificationsChat />
            <Link
                v-if="showLogout"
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
</template>

<style scoped>
.nav-pills .nav-link.active {
    background-color: var(--patudo-terracota, #c2410c) !important;
    color: #ffffff !important;
}

.nav-pills .nav-link:not(.active):hover {
    color: var(--patudo-terracota, #c2410c) !important;
}
</style>
