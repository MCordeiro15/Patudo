<script setup lang="ts">
defineProps<{
    title: string;
    adminName: string;
    adminAvatar: string | null;
    subtitle?: string;
}>();
</script>

<template>
    <header class="main-header">
        <div>
            <h1>{{ title }}</h1>
            <p v-if="subtitle" class="subtitle">{{ subtitle }}</p>
        </div>
        <div class="admin-chip">
            <span>{{ adminName }}</span>
            <img v-if="adminAvatar" :src="adminAvatar" :alt="adminName" class="admin-avatar" />
            <span v-else class="admin-avatar" aria-hidden="true"></span>
        </div>
    </header>
</template>
