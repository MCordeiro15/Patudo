<!-- Modal genérico de confirmação de eliminação. -->
<!-- Generic delete-confirmation modal. -->
<script setup lang="ts">

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'confirmed'): void;
}>();

defineProps<{
    show: boolean;
    title: string;
    itemName?: string;
    deleting?: boolean;
    variant?: 'danger' | 'primary';
}>();

const close = () => {
    emit('close');
};

const confirm = () => {
    emit('confirmed');
};
</script>

<template>
    <div v-if="show" class="patudo-modal-backdrop">
        <!-- Backdrop -->
        <div class="modal-backdrop fade show"></div>

        <!-- Modal -->
        <div
            class="modal fade show d-block"
            tabindex="-1"
            role="dialog"
            @keydown.escape="close"
        >
            <div
                class="modal-dialog modal-dialog-centered modal-sm"
                role="document"
            >
                <div
                    class="modal-content bg-white rounded-4"
                    :class="variant === 'primary' ? 'border border-primary' : 'border border-danger'"
                >
                    <!-- Header -->
                    <div
                        class="modal-header border-bottom"
                        :class="variant === 'primary' ? 'border-primary' : 'border-danger'"
                    >
                        <h5
                            class="modal-title fw-bold"
                            :class="variant === 'primary' ? 'text-primary' : 'texto-danger'"
                        >
                            {{ title }}
                        </h5>
                        <button
                            type="button"
                            class="btn-close"
                            @click="close"
                            aria-label="Fechar"
                        ></button>
                    </div>

                    <!-- Body -->
                    <div class="modal-body text-center py-4">
                        <p class="mb-0">
                            Tem a certeza que quer remover
                            <strong>{{ itemName ?? 'este item' }}</strong
                            >?
                        </p>
                        <p class="text-muted small">
                            Esta ação não pode ser desfeita.
                        </p>
                    </div>

                    <!-- Footer -->
                    <div
                        class="modal-footer border-top d-flex gap-2"
                        :class="variant === 'primary' ? 'border-primary' : 'border-danger'"
                    >
                        <button
                            type="button"
                            class="btn btn-outline-danger-secondary rounded-pill flex-fill"
                            @click="close"
                            :disabled="deleting"
                        >
                            Cancelar
                        </button>
                        <button
                            type="button"
                            class="btn btn-outline-danger rounded-pill flex-fill"
                            @click="confirm"
                            :disabled="deleting"
                        >
                            {{ deleting ? 'A remover...' : 'Remover' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.texto-danger {
    color: #9e3d3d;
}
</style>
