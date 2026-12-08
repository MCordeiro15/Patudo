<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PetsitterNavigation from '@/components/PetsitterNavigation.vue';
import PetsitterSearchResults, {
    type PetsitterSearchResult,
} from '@/components/PetsitterSearchResults.vue';
import {
    ensureCsrfCookie,
    petsitterApiFetch,
} from '@/composables/usePetsitterApi';

interface FavouriteApiData {
    user_id: number;
}

const petsitters = ref<PetsitterSearchResult[]>([]);
const favourites = ref<number[]>([]);
const error = ref<string | null>(null);
const loading = ref(true);

async function loadPetsitters(): Promise<void> {
    const response = await petsitterApiFetch('/api/petsitters');

    if (!response.ok) {
        throw new Error('Não foi possível carregar os petsitters.');
    }

    const data = await response.json();
    const results: PetsitterSearchResult[] = data.data ?? data;
    petsitters.value = results.filter(({ user }) => Boolean(user?.name));
}

async function loadFavourites(): Promise<void> {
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

    <main class="min-vh-100 py-4 patudo-page patudo-page-shell">
        <div class="container">
            <PetsitterNavigation />

            <h1 class="h2 m-5">Encontra o cuidador ideal para o teu animal</h1>

            <PetsitterSearchResults
                :petsitters="petsitters"
                :favorite-ids="favourites"
                :loading="loading"
                :error="error"
                :show-favorites="true"
                @toggle-favorite="toggleFavourite"
                @clear-error="error = null"
            />
        </div>
    </main>
</template>
