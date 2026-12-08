<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ChevronRight, Heart, MapPin, Star } from '@lucide/vue';

export interface PetsitterSearchResult {
    user_id: number;
    avatar_url?: string | null;
    service_location: string;
    price_per_day: number;
    average_rating: number | string | null;
    reviews_count: number;
    user: {
        id: number;
        name: string;
    };
}

defineProps<{
    petsitters: PetsitterSearchResult[];
    favoriteIds: number[];
    loading: boolean;
    error: string | null;
    showFavorites: boolean;
}>();

const emit = defineEmits<{
    toggleFavorite: [petsitterId: number];
    clearError: [];
}>();

const serviceLabels = ['Passeios', 'Hospedagem'];
const formatRating = (petsitter: PetsitterSearchResult): string =>
    `${Number(petsitter.average_rating ?? 0)
        .toFixed(1)
        .replace('.', ',')} (${petsitter.reviews_count ?? 0})`;
</script>

<template>
    <div
        v-if="error"
        class="alert alert-danger alert-dismissible fade show mb-4"
        role="alert"
    >
        {{ error }}
        <button
            type="button"
            class="btn-close"
            aria-label="Fechar"
            @click="emit('clearError')"
        />
    </div>

    <div v-if="loading" class="text-center py-5">
        <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">A carregar...</span>
        </div>
    </div>

    <div v-else-if="petsitters.length === 0" class="text-center py-5">
        <p class="text-muted">Nenhum petsitter disponível no momento.</p>
    </div>

    <div v-else class="row g-3">
        <div
            v-for="petsitter in petsitters"
            :key="petsitter.user_id"
            class="col-12 col-md-6 col-lg-4"
        >
            <article
                class="card petsitter-card h-100 overflow-hidden border border-primary rounded-5"
            >
                <div
                    class="position-relative d-flex justify-content-center align-items-center border-bottom border-primary py-4"
                >
                    <img
                        v-if="petsitter.avatar_url"
                        :src="petsitter.avatar_url"
                        :alt="petsitter.user.name"
                        class="patudo-petsitter-avatar"
                        style="
                            width: 80px;
                            height: 80px;
                            object-fit: cover;
                            border-radius: 50%;
                        "
                    />
                    <div v-else class="display-2">🐾</div>

                    <button
                        v-if="showFavorites"
                        type="button"
                        class="btn position-absolute top-0 end-0 m-3 p-0 text-primary"
                        :aria-label="
                            favoriteIds.includes(petsitter.user_id)
                                ? `Remover ${petsitter.user.name} dos favoritos`
                                : `Adicionar ${petsitter.user.name} aos favoritos`
                        "
                        :aria-pressed="favoriteIds.includes(petsitter.user_id)"
                        @click="emit('toggleFavorite', petsitter.user_id)"
                    >
                        <Heart
                            :size="32"
                            :fill="
                                favoriteIds.includes(petsitter.user_id)
                                    ? 'currentColor'
                                    : 'transparent'
                            "
                            stroke-width="2.5"
                        />
                    </button>
                </div>

                <div class="p-4 border-bottom border-primary">
                    <div
                        class="d-flex justify-content-between align-items-start gap-2"
                    >
                        <h2 class="h3 mb-1">{{ petsitter.user.name }}</h2>
                        <div
                            class="d-flex align-items-center gap-1 text-dark text-nowrap"
                        >
                            <Star
                                :size="24"
                                class="text-warning"
                                fill="currentColor"
                            />
                            <span>{{ formatRating(petsitter) }}</span>
                        </div>
                    </div>

                    <div
                        class="d-flex align-items-center gap-1 text-muted mb-2"
                    >
                        <MapPin :size="17" />
                        <span>{{ petsitter.service_location }}</span>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <span
                            v-for="service in serviceLabels"
                            :key="service"
                            class="badge rounded-pill text-bg-success px-3 py-2"
                        >
                            {{ service }}
                        </span>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-end p-4">
                    <div>
                        <p class="mb-0 small">A partir de</p>
                        <p class="h3 mb-0">{{ petsitter.price_per_day }} €</p>
                    </div>

                    <Link
                        :href="`/petsitters/${petsitter.user_id}`"
                        class="btn btn-outline-primary rounded-pill d-inline-flex align-items-center gap-2 px-4 py-2 fw-semibold"
                    >
                        Ver perfil
                        <ChevronRight :size="20" />
                    </Link>
                </div>
            </article>
        </div>
    </div>
</template>

<style scoped>
.badge {
    background-color: var(--patudo-verde) !important;
    color: #ffffff !important;
}
</style>
