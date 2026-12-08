<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import BookingList from '@/components/BookingList.vue';
import PetsitterNavigation from '@/components/PetsitterNavigation.vue';

// A página é partilhada: petsitters veem pedidos recebidos e donos veem os seus pedidos pendentes.
const page = usePage<{ auth: { isAdmin: boolean; user: { is_petsitter?: boolean } | null } }>();
const viewerIsPetsitter = computed(() => page.props.auth.user?.is_petsitter === true);
const showOwnerNavigation = computed(() => !viewerIsPetsitter.value || page.props.auth.isAdmin);
</script>

<template>
    <Head title="Pedidos de reserva" />

    <main class="min-vh-100 py-4 patudo-page patudo-page-shell">
        <div class="container">
            <!-- Navbar -->
            <PetsitterNavigation
                active="orders"
                :show-owner-navigation="showOwnerNavigation"
            />

            <h1 class="text-center fw-bold display-5 mt-5 mb-5">Pedidos de reserva</h1>

            <!-- Lista de pedidos -->
            <BookingList
                :role="viewerIsPetsitter ? 'petsitter' : 'owner'"
                :pending-only="!viewerIsPetsitter"
            />
        </div>

    </main>
</template>

