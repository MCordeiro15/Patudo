import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export interface AdminNavItem {
    label: string;
    href: string;
    badge?: number;
}

export function useAdminPage(activeHref: string) {
    const page = usePage();
    const counts = computed(() => (page.props.adminCounts ?? {}) as Record<string, number>);
    const adminUser = computed(() => (page.props.auth?.user ?? null) as {
        name?: string;
        avatar?: string;
        avatar_url?: string;
    } | null);

    const navigation = computed<AdminNavItem[]>(() => [
        { label: 'Utilizadores', href: '/admin/users' },
        { label: 'Verificações', href: '/admin/petsitters/pending', badge: counts.value.pending_petsitters },
        { label: 'Reservas', href: '/admin/bookings' },
        { label: 'Avaliações', href: '/admin/reviews' },
        { label: 'Denúncias', href: '/admin/reports', badge: counts.value.open_reports },
        { label: 'Suporte', href: '/admin/support', badge: counts.value.open_support },
        { label: 'Definições', href: '/admin/settings' },
    ]);

    return {
        page,
        navigation,
        activeHref,
        adminName: computed(() => adminUser.value?.name ?? 'Administrador'),
        adminAvatar: computed(() => adminUser.value?.avatar || adminUser.value?.avatar_url || null),
        logout: () => router.post('/logout'),
    };
}

export function getXsrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export function adminApiFetch(url: string, options: RequestInit = {}): Promise<Response> {
    return fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': getXsrfToken(),
            ...options.headers,
        },
    });
}

