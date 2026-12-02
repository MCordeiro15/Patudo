<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Settings, UserRound } from '@lucide/vue';

const page = usePage<{ auth: { user: { id: number } | null } }>();
</script>

<template>
    <div v-if="page.props.auth.user" class="dropdown account-settings-menu">
        <button
            type="button"
            class="p-0 border-0 bg-transparent text-dark"
            data-bs-toggle="dropdown"
            aria-expanded="false"
            aria-label="Abrir opções da conta"
            title="Opções da conta"
        >
            <UserRound :size="25" />
        </button>
        <ul class="dropdown-menu dropdown-menu-end account-settings-dropdown">
            <li><h6 class="dropdown-header">A minha conta</h6></li>
            <li>
                <Link
                    class="dropdown-item d-flex align-items-center gap-2"
                    href="/profile"
                    prefetch
                >
                    <UserRound :size="16" />
                    <span>O meu perfil</span>
                </Link>
            </li>
            <li>
                <Link
                    class="dropdown-item d-flex align-items-center gap-2"
                    href="/settings/profile"
                    prefetch
                >
                    <Settings :size="16" />
                    <span>Editar perfil</span>
                </Link>
            </li>
        </ul>
    </div>
</template>

<style scoped>
.account-settings-dropdown {
    min-width: 16rem;
    border: 1px solid var(--patudo-terracota);
    border-radius: 1rem;
    box-shadow: 0 0.5rem 1rem rgb(46 29 20 / 12%);
}

.account-settings-dropdown .dropdown-item {
    color: var(--patudo-castanhoDark);
}

.account-settings-dropdown .dropdown-item:hover,
.account-settings-dropdown .dropdown-item:focus,
.account-settings-dropdown .dropdown-item:active {
    background-color: var(--patudo-bege);
    color: var(--patudo-terracota);
}
</style>
