<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import logoPatudo from '@/../../assets/logoPatudo.svg';
import PetsitterNavigation from '@/components/PetsitterNavigation.vue';
import PetsitterSearchResults, {
    type PetsitterSearchResult,
} from '@/components/PetsitterSearchResults.vue';
import {
    ensureCsrfCookie,
    petsitterApiFetch,
} from '@/composables/usePetsitterApi';

interface Auth {
    user: {
        id: number;
        name: string;
        email: string;
    } | null;
}

interface FavouriteApiData {
    user_id: number;
}

const props = defineProps<{ auth: Auth }>();
const petsitters = ref<PetsitterSearchResult[]>([]);
const favourites = ref<number[]>([]);
const error = ref<string | null>(null);
const loading = ref(true);

async function loadPetsitters(): Promise<void> {
    const response = await petsitterApiFetch('/api/petsitters/public');

    if (!response.ok) {
        throw new Error('Não foi possível carregar os petsitters.');
    }

    const data = await response.json();
    const results: PetsitterSearchResult[] = data.data ?? data;
    petsitters.value = results.filter(({ user }) => Boolean(user?.name));
}

async function loadFavourites(): Promise<void> {
    if (!props.auth.user) return;

    const response = await petsitterApiFetch('/api/favourites');
    if (!response.ok) return;

    const data = await response.json();
    const results: FavouriteApiData[] = data.data ?? data;
    favourites.value = results.map(({ user_id }) => user_id);
}

async function loadPage(): Promise<void> {
    try {
        await ensureCsrfCookie();
        await Promise.all([loadPetsitters(), loadFavourites()]);
    } catch (e) {
        error.value =
            e instanceof Error
                ? e.message
                : 'Ocorreu um erro ao carregar os petsitters.';
    } finally {
        loading.value = false;
    }
}

async function toggleFavourite(petsitterId: number): Promise<void> {
    if (!props.auth.user) {
        router.visit('/login');
        return;
    }

    const isFavourited = favourites.value.includes(petsitterId);
    const previousFavourites = favourites.value;
    favourites.value = isFavourited
        ? favourites.value.filter((id) => id !== petsitterId)
        : [...favourites.value, petsitterId];

    try {
        await ensureCsrfCookie();
        const response = await petsitterApiFetch(
            isFavourited ? `/api/favourites/${petsitterId}` : '/api/favourites',
            isFavourited
                ? { method: 'DELETE' }
                : {
                      method: 'POST',
                      body: JSON.stringify({ petsitter_id: petsitterId }),
                  },
        );

        if (response.status === 401) {
            favourites.value = previousFavourites;
            router.visit('/login');
            return;
        }

        if (!response.ok) {
            throw new Error(
                isFavourited
                    ? 'Não foi possível remover dos favoritos.'
                    : 'Não foi possível adicionar aos favoritos.',
            );
        }
    } catch (e) {
        favourites.value = previousFavourites;
        error.value = e instanceof Error ? e.message : 'Ocorreu um erro.';
    }
}

onMounted(() => {
    void loadPage();
});
</script>

<template>
    <Head title="Procurar Petsitter" />

    <main class="patudo-content patudo-page-shell flex-column flex-grow-1 py-4">
        <div class="container">
            <PetsitterNavigation
                v-if="auth.user"
                :show-logout="false"
                large-brand
            />

            <div
                v-else
                class="d-flex align-items-center justify-content-between"
            >
                <a
                    class="navbar-brand fw-bold fs-3 d-flex align-items-center gap-2 mb-0"
                    href="/"
                >
                    <img
                        :src="logoPatudo"
                        alt="Patudo"
                        width="70"
                        height="70"
                    />
                    <span>Patudo</span>
                </a>
                <div class="d-flex gap-2 col-6 col-md-4 col-lg-3">
                    <Link
                        href="/login"
                        class="btn btn-primary rounded-pill w-50 py-2 fw-bold"
                    >
                        Login
                    </Link>
                    <Link
                        href="/register"
                        class="btn btn-outline-primary rounded-pill w-50 py-2 fw-bold"
                    >
                        Registar
                    </Link>
                </div>
            </div>

            <h1 class="h2 m-5">Encontra o cuidador ideal para o teu animal</h1>

            <PetsitterSearchResults
                :petsitters="petsitters"
                :favorite-ids="favourites"
                :loading="loading"
                :error="error"
                :show-favorites="Boolean(auth.user)"
                @toggle-favorite="toggleFavourite"
                @clear-error="error = null"
            />
        </div>
    </main>
</template>
