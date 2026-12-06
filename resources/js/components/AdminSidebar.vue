<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import logoPatudo from '@/../../assets/logoPatudo.svg';
import type { AdminNavItem } from '@/composables/useAdminPage';

defineProps<{
    items: AdminNavItem[];
    activeHref: string;
    onLogout: () => void;
}>();

const isActive = (item: AdminNavItem, activeHref: string) =>
    activeHref === item.href || activeHref.startsWith(`${item.href}/`);
</script>

<template>
    <aside class="patudo-navbar" aria-label="Menu de administração">
        <Link class="navbar-brand fw-bold fs-3 d-flex align-items-center gap-2" href="/">
            <img :src="logoPatudo" alt="Patudo" width="70" height="70" />
            <span>Patudo</span>
        </Link>

        <div class="navbar-section-title">Administração</div>

        <nav class="navbar-nav">
            <Link
                v-for="item in items"
                :key="item.href"
                :href="item.href"
                class="navbar-link"
                :class="{ active: isActive(item, activeHref) }"
                :aria-current="isActive(item, activeHref) ? 'page' : undefined"
            >
                <span>{{ item.label }}</span>
                <span v-if="item.badge" class="navbar-badge">{{ item.badge }}</span>
            </Link>
        </nav>

        <div class="navbar-footer">
            <button
                type="button"
                class="navbar-link logout w-100 border-0 bg-transparent text-start"
                @click="onLogout"
            >
                Terminar sessão
            </button>
        </div>
    </aside>
</template>
