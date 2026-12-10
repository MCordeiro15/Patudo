<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Heart, LogOut, Search, Star, UserRound } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import logoPatudo from '@/../../assets/logoPatudo.svg';
import AdminNavigationMenu from '@/components/AdminNavigationMenu.vue';
import HeaderNotificationsChat from '@/components/HeaderNotificationsChat.vue';
import { petsitterApiFetch } from '@/composables/usePetsitterApi';

interface FavoritePetsitter {
    id: number;
    user_id?: number;
    petsitter_id?: number;
    name?: string;
    city?: string;
    service_location?: string;
    average_rating?: number | null;
    reviews_count?: number;
    price_per_hour?: number | null;
    price_per_day?: number | null;
    avatar_url?: string | null;
    accepted_animal_types?: string[] | null;
    user?: { name: string };
}

const animalLabelMap: Record<string, string> = {
    dog: 'Dogs',
    dogs: 'Dogs',
    cat: 'Cats',
    cats: 'Cats',
};

function formatAnimalTag(animal: string): string {
    const key = animal.toLowerCase();
    return animalLabelMap[key] ?? animal;
}

const favourites = ref<FavoritePetsitter[]>([]);
const feedback = ref('');
const isLoading = ref(true);

const loadFavourites = async () => {
    try {
        const response = await petsitterApiFetch('/api/favourites');
        if (!response.ok) {
            feedback.value = 'Não foi possível carregar os favoritos.';
            return;
        }

        const data = await response.json();
        favourites.value = data.data ?? data;
    } catch {
        feedback.value = 'Não foi possível carregar os favoritos.';
    } finally {
        isLoading.value = false;
    }
};

const removeFavourite = async (petsitterId: number) => {
    try {
        const response = await petsitterApiFetch(
            `/api/favourites/${petsitterId}`,
            { method: 'DELETE' },
        );
        if (!response.ok) {
            feedback.value = 'Não foi possível remover dos favoritos.';
            return;
        }

        favourites.value = favourites.value.filter(
            (petsitter) =>
                (petsitter.petsitter_id ??
                    petsitter.user_id ??
                    petsitter.id) !== petsitterId,
        );
    } catch {
        feedback.value = 'Não foi possível remover dos favoritos.';
    }
};

const logout = () => router.post('/logout');

onMounted(() => {
    void loadFavourites();
});
</script>

<template>
    <Head title="Petsitters Favoritos" />
    <main class="patudo-content patudo-page-shell flex-column flex-grow-1">
        <div class="container">
            <!-- Navbar Superior com Logout -->
            <nav
                class="navbar navbar-expand-lg bg-white border border-primary rounded-4 mt-lg-4 px-3 px-md-4 position-relative"
            >
                <a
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
                </a>

                <div
                    class="nav nav-pills border rounded-pill p-1 position-absolute start-50 translate-middle-x d-none d-lg-flex"
                >
                    <a class="nav-link text-dark rounded-pill px-4" href="/"
                        >Início</a
                    >
                    <a
                        class="nav-link text-dark rounded-pill px-4"
                        href="/orders"
                        >Pedidos</a
                    >
                    <a
                        class="nav-link active rounded-pill px-4"
                        href="/favorites"
                        >Favoritos</a
                    >
                    <a
                        class="nav-link text-dark rounded-pill px-4"
                        href="/reservations"
                        >Reservas</a
                    >
                    <AdminNavigationMenu />
                </div>

                <div class="d-flex align-items-center gap-3 ms-auto">
                    <HeaderNotificationsChat />
                    <button
                        type="button"
                        class="btn btn-outline-danger rounded-pill d-flex align-items-center gap-2 px-3"
                        @click="logout"
                    >
                        <LogOut :size="16" />
                        <span>Sair</span>
                    </button>
                </div>
            </nav>

            <header class="favorites-intro text-center mt-xl-4">
                <h1 class="fw-semibold display-5 mb-2">Petsitters favoritos</h1>
                <p class="text-muted mt-3 mb-4">
                    Aqui podes ver os petsitters que guardaste nos teus
                    favoritos.
                </p>
            </header>

            <div v-if="feedback" class="alert alert-info text-center mb-4">
                {{ feedback }}
            </div>

            <div
                v-if="isLoading"
                class="favorites-loading text-center text-muted py-5"
                role="status"
            >
                <span
                    class="spinner-border spinner-border-sm me-2"
                    aria-hidden="true"
                ></span>
                A carregar os teus favoritos...
            </div>

            <section
                v-else-if="!feedback && favourites.length === 0"
                class="empty-favorites text-center mx-auto my-5"
                aria-labelledby="empty-favorites-title"
            >
                <div
                    class="empty-favorites-icon mx-auto mb-4"
                    aria-hidden="true"
                >
                    <Heart :size="38" stroke-width="1.8" />
                </div>
                <p class="empty-favorites-eyebrow mb-2">
                    O teu espaço especial
                </p>
                <h2 id="empty-favorites-title" class="h3 fw-bold mb-3">
                    Ainda não tens favoritos
                </h2>
                <p class="empty-favorites-description mx-auto mb-4">
                    Guarda os petsitters de que gostas e encontra-os facilmente
                    aqui quando precisares.
                </p>
                <a
                    href="/petsitters"
                    class="btn btn-primary empty-favorites-cta rounded-pill px-4 py-3 fw-semibold d-inline-flex align-items-center gap-2"
                >
                    <Search :size="18" />
                    Descobrir petsitters
                </a>
                <p class="empty-favorites-hint mt-3 mb-0">
                    Explora perfis e adiciona-os aos teus favoritos com um
                    toque.
                </p>
            </section>

            <!-- Lista de Cards de Favoritos -->
            <div
                v-for="fav in favourites"
                :key="fav.id"
                class="card bg-white border border-primary rounded-4 p-4 mb-3 align-items-center flex-column flex-xl-row justify-content-between gap-3 shadow-sm favorite-card"
            >
                <!-- Esquerda: Avatar + Info -->
                <div class="d-flex align-items-center gap-4">
                    <div
                        class="profile-avatar rounded-circle border border-primary overflow-hidden d-flex align-items-center justify-content-center flex-shrink-0"
                    >
                        <img
                            v-if="fav.avatar_url"
                            :src="fav.avatar_url"
                            alt="Avatar"
                            class="w-100 h-100 object-fit-cover"
                        />
                        <UserRound v-else :size="48" class="text-primary" />
                    </div>

                    <div>
                        <h2 class="h5 fw-bold mb-1">
                            {{ fav.user?.name ?? fav.name ?? 'Petsitter' }}
                        </h2>
                        <p class="text-muted small mb-1">
                            {{
                                fav.service_location ??
                                fav.city ??
                                'Localização'
                            }}
                        </p>
                        <div
                            class="d-flex align-items-center gap-1 text-muted small"
                        >
                            <Star :size="16" fill="#f5b301" stroke="#f5b301" />
                            <span>{{
                                fav.average_rating
                                    ? Number(fav.average_rating).toFixed(1)
                                    : '5.0'
                            }}</span>
                            <span class="text-muted"
                                >({{ fav.reviews_count ?? 0 }} avaliações)</span
                            >
                        </div>
                    </div>
                </div>

                <!-- Centro: Tags maiores entre o nome e o preço -->
                <div
                    class="d-flex align-items-center justify-content-center flex-wrap gap-3 mx-xl-auto px-3"
                >
                    <span
                        v-for="animal in fav.accepted_animal_types ?? [
                            'cats',
                            'dogs',
                        ]"
                        :key="animal"
                        class="tag-pill"
                    >
                        {{ formatAnimalTag(animal) }}
                    </span>
                </div>

                <!-- Direita: Preço + Ver perfil + Coração -->
                <div class="d-flex align-items-center gap-4">
                    <div class="text-end px-2">
                        <p class="fw-bold fs-5 mb-0">
                            {{ fav.price_per_hour ?? fav.price_per_day ?? 10 }}
                            €/hora
                        </p>
                        <small class="text-muted">Disponível esta semana</small>
                    </div>

                    <div class="d-flex align-items-center gap-3">
                        <a
                            :href="`/petsitters/${fav.petsitter_id ?? fav.user_id ?? fav.id}`"
                            class="btn btn-primary px-4 py-2 text-white fw-semibold profile-btn"
                        >
                            Ver perfil
                        </a>
                        <button
                            type="button"
                            class="border-0 bg-transparent p-0 shadow-none"
                            @click="
                                removeFavourite(
                                    fav.petsitter_id ?? fav.user_id ?? fav.id,
                                )
                            "
                        >
                            <Heart :size="26" fill="#c8470f" stroke="#c8470f" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </main>
</template>

<style scoped>
.profile-avatar {
    width: 90px;
    height: 90px;
}
.tag-pill {
    background-color: #587257 !important;
    color: #ffffff !important;
    border-radius: 50rem;
    font-size: 0.9rem;
    padding: 0.35rem 2.2rem;
    min-width: 118px;
    text-align: center;
    line-height: 1.25;
}
.favorite-card {
    border-color: #e8c08f !important;
    border-radius: 1rem;
}

h1,
h2,
p {
    color: #3a1a0a;
}

.favorites-intro p {
    color: #75665f !important;
}

.empty-favorites {
    max-width: 700px;
    padding: clamp(2rem, 6vw, 4rem) clamp(1.25rem, 5vw, 3.5rem);
    border: 1px solid #f0d7c3;
    border-radius: 2rem;
    background:
        radial-gradient(
            ellipse at top,
            rgba(255, 239, 222, 0.9),
            transparent 68%
        ),
        #fffaf6;
    box-shadow: 0 1rem 3rem rgba(91, 48, 23, 0.07);
}

.empty-favorites-icon {
    width: 84px;
    height: 84px;
    display: grid;
    place-items: center;
    border: 1px solid #f2d5be;
    border-radius: 50%;
    background: #fff;
    color: #c8470f;
    box-shadow: 0 0.5rem 1.5rem rgba(91, 48, 23, 0.08);
}

.empty-favorites-eyebrow {
    color: #bd4a18 !important;
    font-size: 0.8rem;
    font-weight: 700;
    letter-spacing: 0.1em;
    text-transform: uppercase;
}

.empty-favorites-description {
    max-width: 430px;
    color: #75665f !important;
    line-height: 1.7;
}

.empty-favorites-hint {
    color: #8a7b73 !important;
    font-size: 0.875rem;
}

.empty-favorites-cta {
    --bs-btn-active-bg: var(--patudo-terracota-hover);
    --bs-btn-active-border-color: var(--patudo-terracota-hover);
    --bs-btn-active-color: #ffffff;
    --bs-btn-focus-shadow-rgb: 194, 65, 12;
}

.empty-favorites-cta:focus:not(:focus-visible) {
    box-shadow: none;
}

.favorites-loading {
    min-height: 270px;
}

@media (max-width: 575.98px) {
    .empty-favorites {
        border-radius: 1.5rem;
    }

    .empty-favorites h2 {
        font-size: 1.4rem;
    }
}
</style>
