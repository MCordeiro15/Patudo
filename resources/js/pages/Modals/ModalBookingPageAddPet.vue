<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import type { Animal, AnimalFormErrors } from '@/types';
import InputError from '@/components/InputError.vue';

const props = defineProps<{ show: boolean }>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'created', animal: Animal): void;
}>();

const name = ref('');
const sanitizeName = (value: string) => value.replace(/[^\p{L} ]/gu, '');
const species = ref<'Cão' | 'Gato' | ''>('');
const breed = ref('');
const sanitizeBreed = (value: string) => value.replace(/\p{N}/gu, '');
const age = ref<string>('');
const notes = ref('');
const photoFile = ref<File | null>(null);
const photoPreview = ref<string | null>(null);
const photoInput = ref<HTMLInputElement | null>(null);
const errors = ref<AnimalFormErrors>({});
const generalError = ref('');
const submitting = ref(false);

const isValid = computed(
    () =>
        name.value.trim().length > 0 &&
        species.value !== '' &&
        breed.value.trim().length > 0 &&
        age.value !== '',
);

const handleNameInput = (event: Event) => {
    const input = event.target as HTMLInputElement;
    name.value = sanitizeName(input.value);
    input.value = name.value;
};

const handleBreedInput = (event: Event) => {
    const input = event.target as HTMLInputElement;
    breed.value = sanitizeBreed(input.value);
    input.value = breed.value;
};

const clearPreview = () => {
    if (photoPreview.value) URL.revokeObjectURL(photoPreview.value);
    photoPreview.value = null;
};

const resetForm = () => {
    name.value = '';
    species.value = '';
    breed.value = '';
    age.value = '';
    notes.value = '';
    photoFile.value = null;
    if (photoInput.value) photoInput.value.value = '';
    clearPreview();
    errors.value = {};
    generalError.value = '';
};

const close = () => {
    if (submitting.value) return;
    resetForm();
    emit('close');
};

const handlePhotoChange = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) return;

    if (!['image/jpeg', 'image/png'].includes(file.type) || file.size > 5 * 1024 * 1024) {
        generalError.value = 'Seleciona uma imagem JPG ou PNG até 5 MB.';
        if (photoInput.value) photoInput.value.value = '';
        return;
    }

    clearPreview();
    photoFile.value = file;
    photoPreview.value = URL.createObjectURL(file);
    generalError.value = '';
};

const submit = async () => {
    if (!isValid.value) return;

    errors.value = {};
    generalError.value = '';
    submitting.value = true;

    try {
        await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });
        const xsrfToken = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '';

        const body = new FormData();
        body.append('name', name.value.trim());
        body.append('species', species.value);
        body.append('breed', breed.value.trim());
        body.append('age', String(Number(age.value)));
        body.append('size', 'medium');
        if (notes.value.trim()) body.append('special_needs', notes.value.trim());
        if (photoFile.value) body.append('photo', photoFile.value);

        const response = await fetch('/api/animals', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': decodeURIComponent(xsrfToken),
            },
            body,
        });

        const payload = await response.json().catch(() => ({}));

        if (response.ok) {
            emit('created', payload.data as Animal);
            resetForm();
            emit('close');
        } else if (payload.errors) {
            errors.value = payload.errors;
        } else {
            generalError.value = payload.message ?? 'Não foi possível guardar o animal.';
        }
    } catch {
        generalError.value = 'Erro de conexão. Tente novamente.';
    } finally {
        submitting.value = false;
    }
};

watch(
    () => props.show,
    (open) => {
        if (!open) resetForm();
    },
);

onBeforeUnmount(clearPreview);
</script>

<template>
    <div
        v-if="show"
        class="patudo-modal-backdrop"
        @click.self="close"
        @keydown.escape="close"
    >
        <div
            class="patudo-modal-card patudo-add-pet-card"
            role="dialog"
            aria-modal="true"
            aria-labelledby="reservation-add-pet-title"
        >
            <button
                type="button"
                class="patudo-close-btn"
                aria-label="Fechar"
                @click="close"
            >
                <svg
                    width="22"
                    height="22"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.6"
                    stroke-linecap="round"
                >
                    <path d="M18 6L6 18M6 6l12 12" />
                </svg>
            </button>

            <div class="mb-2">
                <h2 id="reservation-add-pet-title" class="patudo-modal-title">
                    Adicionar animal
                </h2>
            </div>

            <form @submit.prevent="submit" novalidate>
                <div
                    v-if="generalError"
                    class="alert alert-danger rounded-3 py-2 small mb-3"
                    role="alert"
                >
                    {{ generalError }}
                </div>

                <div class="d-flex align-items-center gap-3 mb-4">
                    <label
                        for="reservation-pet-photo"
                        class="patudo-pet-photo-circle flex-shrink-0"
                        title="Escolher fotografia"
                    >
                        <img
                            v-if="photoPreview"
                            :src="photoPreview"
                            alt="Fotografia do animal"
                            class="patudo-pet-photo-img"
                        />
                        <svg
                            v-else
                            width="34"
                            height="34"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.6"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <rect x="3" y="3" width="18" height="18" rx="2" />
                            <circle cx="8.5" cy="8.5" r="1.5" />
                            <path d="M21 15l-5-5L5 21" />
                        </svg>
                    </label>

                    <label
                        for="reservation-pet-photo"
                        class="btn-patudo-avatar-pill"
                    >
                        Alterar foto
                    </label>

                    <input
                        id="reservation-pet-photo"
                        ref="photoInput"
                        class="d-none"
                        type="file"
                        accept="image/jpeg,image/png"
                        @change="handlePhotoChange"
                    />
                </div>
                <InputError :message="errors.photo?.[0]" class="mb-3" />

                <div class="mb-3">
                    <label for="reservation-pet-name" class="patudo-field-label">
                        Nome *
                    </label>
                    <input
                        id="reservation-pet-name"
                        :value="name"
                        @input="handleNameInput"
                        class="patudo-bordered-input"
                        :class="{ 'is-invalid': errors.name }"
                        maxlength="255"
                        required
                    />
                    <InputError :message="errors.name?.[0]" />
                </div>

                <fieldset class="mb-3">
                    <legend class="patudo-field-label">Espécie *</legend>
                    <div class="d-flex gap-2">
                        <label
                            class="patudo-species-option flex-fill"
                            :class="{ 'patudo-species-option--selected': species === 'Cão' }"
                        >
                            <span>Cão</span>
                            <input v-model="species" type="radio" value="Cão" required />
                        </label>
                        <label
                            class="patudo-species-option flex-fill"
                            :class="{ 'patudo-species-option--selected': species === 'Gato' }"
                        >
                            <span>Gato</span>
                            <input v-model="species" type="radio" value="Gato" required />
                        </label>
                    </div>
                    <InputError :message="errors.species?.[0]" />
                </fieldset>

                <div class="row g-2 mb-3">
                    <div class="col-7">
                        <label for="reservation-pet-breed" class="patudo-field-label">
                            Raça
                        </label>
                        <input
                            id="reservation-pet-breed"
                            :value="breed"
                            @input="handleBreedInput"
                            class="patudo-bordered-input"
                            :class="{ 'is-invalid': errors.breed }"
                            maxlength="255"
                            required
                        />
                        <InputError :message="errors.breed?.[0]" />
                    </div>
                    <div class="col-5">
                        <label for="reservation-pet-age" class="patudo-field-label">
                            Idade (anos)
                        </label>
                        <input
                            id="reservation-pet-age"
                            v-model="age"
                            type="number"
                            min="0"
                            max="99"
                            class="patudo-bordered-input"
                            :class="{ 'is-invalid': errors.age }"
                            required
                        />
                        <InputError :message="errors.age?.[0]" />
                    </div>
                </div>

                <div class="mb-2">
                    <label for="reservation-pet-notes" class="patudo-field-label">
                        Notas para o cuidador
                        <span class="fw-normal">(opcional)</span>
                    </label>
                    <textarea
                        id="reservation-pet-notes"
                        v-model="notes"
                        rows="2"
                        maxlength="1000"
                        class="patudo-bordered-textarea"
                        :class="{ 'is-invalid': errors.special_needs }"
                        placeholder="Alergias, medicação, hábitos..."
                    ></textarea>
                    <InputError :message="errors.special_needs?.[0]" />
                </div>

                <div class="patudo-add-pet-actions pt-2">
                    <button
                        type="button"
                        class="btn btn-outline-danger-secondary"
                        :disabled="submitting"
                        @click="close"
                    >
                        Cancelar
                    </button>
                    <button
                        type="submit"
                        class="btn btn-primary"
                        :disabled="submitting"
                    >
                        {{ submitting ? 'A guardar...' : 'Guardar animal' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

<style scoped>
.patudo-add-pet-card {
    position: relative;
    width: 100%;
    max-width: 480px;
    background-color: #fff8f1;
    border: 1.5px solid #c4450c;
    border-radius: 18px;
    padding: 1.75rem 2rem;
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.15);
    font-family: 'Plus Jakarta Sans', sans-serif;
}

.patudo-close-btn {
    position: absolute;
    top: 1.35rem;
    right: 1.35rem;
    background: transparent;
    border: none;
    color: #231810;
    cursor: pointer;
    padding: 4px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: opacity 0.15s ease;
}

.patudo-close-btn:hover {
    opacity: 0.65;
}

.patudo-modal-title {
    font-size: 1.45rem;
    font-weight: 700;
    color: #231810;
    margin: 0;
}

.patudo-pet-photo-circle {
    width: 96px;
    height: 96px;
    border-radius: 50%;
    border: 1px solid #3d3229;
    background-color: #ffffff;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #8a7a6a;
    cursor: pointer;
}

.patudo-pet-photo-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.btn-patudo-avatar-pill {
    background-color: #ffd8a8;
    color: #231810;
    border: none;
    border-radius: 9999px;
    padding: 0.35rem 1.25rem;
    font-size: 0.82rem;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 0.15s ease;
}

.btn-patudo-avatar-pill:hover {
    background-color: #ffc987;
}

.patudo-field-label {
    display: block;
    font-size: 0.84rem;
    font-weight: 700;
    color: #231810;
    margin-bottom: 0.35rem;
}

.patudo-bordered-input {
    width: 100%;
    background-color: #ffffff;
    border: 1px solid #d98a6c;
    border-radius: 9999px;
    padding: 0 1rem;
    height: 2.5rem;
    font-size: 0.86rem;
    color: #231810;
    outline: none;
    transition:
        border-color 0.15s ease,
        box-shadow 0.15s ease;
}

.patudo-bordered-input:focus {
    border-color: #c4450c;
    box-shadow: 0 0 0 2px rgba(196, 69, 12, 0.18);
}

.patudo-bordered-textarea {
    width: 100%;
    background-color: #ffffff;
    border: 1px solid #d98a6c;
    border-radius: 10px;
    padding: 0.65rem 0.9rem;
    font-size: 0.86rem;
    color: #231810;
    resize: none;
    outline: none;
    transition:
        border-color 0.15s ease,
        box-shadow 0.15s ease;
}

.patudo-bordered-textarea:focus {
    border-color: #c4450c;
    box-shadow: 0 0 0 2px rgba(196, 69, 12, 0.18);
}

.patudo-species-option {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background-color: #ffffff;
    border: 1px solid #d98a6c;
    border-radius: 9999px;
    padding: 0.55rem 1rem;
    font-size: 0.86rem;
    font-weight: 600;
    color: #231810;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background-color 0.15s ease;
}

.patudo-species-option input[type='radio'] {
    accent-color: #c4450c;
    width: 15px;
    height: 15px;
    margin: 0;
}

.patudo-species-option--selected {
    border-color: #c4450c;
    background-color: #fff3ea;
}

.patudo-add-pet-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
}
</style>
