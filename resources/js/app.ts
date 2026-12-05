// Ponto de entrada principal da aplicação Vue.js. Inicializa o Inertia.js, configura o router e monta a aplicação.
// Main entry point of the Vue.js application. Initializes Inertia.js, configures the router, and mounts the application.
import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { loadUser } from '@/composables/useAuth';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import '../css/app.css';
import '../css/patudo-modals.css';

if (typeof window !== 'undefined') {
    void import('bootstrap');

    const originalFetch = window.fetch.bind(window);
    window.fetch = async (input: RequestInfo | URL, init?: RequestInit) => {
        const response = await originalFetch(input, init);

        if (
            response.status === 403 &&
            !window.location.pathname.startsWith('/support')
        ) {
            const responseUrl = new URL(response.url, window.location.origin);

            if (responseUrl.pathname.startsWith('/api/')) {
                const error = await response
                    .clone()
                    .json()
                    .catch(() => null);

                if (error?.account_status === 'suspended') {
                    window.location.replace('/support');
                }
            }
        }

        return response;
    };
}

const configuredAppName = import.meta.env.VITE_APP_NAME?.trim();
const appName =
    configuredAppName && configuredAppName.toLowerCase() !== 'laravel'
        ? configuredAppName
        : 'Patudo';

// Global 401 interceptor – redirect to /login when the session is missing
router.on('error', (error) => {
    if ((error as { status?: number }).status === 401) {
        window.location.href = '/login';
    }
});

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Homepage':
            case name === 'auth/Login':
            case name === 'auth/Register':
            case name === 'Petsitter/SearchPetsitter':
            case name === 'Petsitter/PublicSearchPetsitter':
            case name === 'Petsitter/Favorites':
            case name === 'Petsitter/Profile':
            case name === 'Owner/Profile':
            case name === 'Petsitter/ProfileOwnerView':
            case name === 'Petsitter/ReservationNotification':
            case name === 'Owner/ReservationNotificationToOwner':
            case name === 'Messages':
            case name === 'Owner/BookingPage':
            case name === 'Payment/PaymentConfirmed':
            case name === 'Support':
            case name === 'SupportTicket':
            case name.startsWith('Admin/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return SettingsLayout;
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();

// Load the authenticated user once on app initialization so all pages
// have access to the session data without repeating the request.
void loadUser();
