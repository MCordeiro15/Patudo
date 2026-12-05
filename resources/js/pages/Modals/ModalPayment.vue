<!-- Modal de confirmação de pagamento da reserva (cartão de crédito). -->
<!-- Booking payment confirmation modal (credit card). -->
<script setup lang="ts">
import { computed, ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        show: boolean;
        // Descrição do serviço, ex: "Serviço de Pet Sitting - Petsitter João"
        serviceLabel?: string;
        amount?: number;
        processing?: boolean;
    }>(),
    {
        serviceLabel: 'Serviço de Pet Sitting',
        amount: 0,
        processing: false,
    },
);

// 'paid' não leva dados do cartão: o pai decide o que fazer (chamar API, redirecionar...).
const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'paid'): void;
}>();

const cardNumber = ref('');
const expiry = ref('');
const cvv = ref('');
const submitted = ref(false);
const cardNumberTouched = ref(false);
const expiryTouched = ref(false);
const cvvTouched = ref(false);

watch(
    () => props.show,
    (visible) => {
        if (visible) {
            cardNumber.value = '';
            expiry.value = '';
            cvv.value = '';
            submitted.value = false;
            cardNumberTouched.value = false;
            expiryTouched.value = false;
            cvvTouched.value = false;
        }
    },
);

const formattedAmount = computed(() => `${props.amount.toFixed(2).replace('.', ',')} €`);

const onCardInput = (e: Event) => {
    cardNumberTouched.value = true;
    const input = e.target as HTMLInputElement;
    const digits = input.value.replace(/\D/g, '').slice(0, 16);
    cardNumber.value = digits.replace(/(.{4})/g, '$1 ').trim();
    input.value = cardNumber.value;
};

const onExpiryInput = (e: Event) => {
    expiryTouched.value = true;
    const input = e.target as HTMLInputElement;
    const digits = input.value.replace(/\D/g, '').slice(0, 4);
    expiry.value = digits.length > 2 ? `${digits.slice(0, 2)}/${digits.slice(2)}` : digits;
    input.value = expiry.value;
};

const onCvvInput = (e: Event) => {
    cvvTouched.value = true;
    const input = e.target as HTMLInputElement;
    cvv.value = input.value.replace(/\D/g, '').slice(0, 3);
    input.value = cvv.value;
};

const cardError = computed(() => {
    const digits = cardNumber.value.replace(/\s/g, '');
    if (!digits) return 'Introduza o número do cartão.';
    return /^\d{16}$/.test(digits) ? '' : 'O número do cartão deve conter 16 algarismos.';
});
const cardValid = computed(() => !cardError.value);

const expiryError = computed(() => {
    const match = expiry.value.match(/^(\d{2})\/(\d{2})$/);
    if (!match) return 'Introduza a validade no formato MM/AA.';

    const month = Number(match[1]);
    if (month < 1 || month > 12) return 'O mês deve estar entre 01 e 12.';

    const year = 2000 + Number(match[2]);
    const now = new Date();
    if (year < now.getFullYear() || (year === now.getFullYear() && month < now.getMonth() + 1)) {
        return 'O cartão está caducado.';
    }

    return '';
});
const expiryValid = computed(() => !expiryError.value);

const cvvError = computed(() => {
    if (!cvv.value) return 'Introduza o CVV.';
    return /^\d{3}$/.test(cvv.value) ? '' : 'O CVV deve conter exatamente 3 algarismos.';
});
const cvvValid = computed(() => !cvvError.value);
const formValid = computed(() => cardValid.value && expiryValid.value && cvvValid.value);

const close = () => emit('close');

const pay = () => {
    submitted.value = true;
    if (formValid.value) emit('paid');
};
</script>

<template>
    <div
        v-if="show"
        class="patudo-modal-backdrop"
        @click.self="close"
        @keydown.escape="close"
    >
        <div
            class="patudo-modal-card patudo-payment-card"
            role="dialog"
            aria-modal="true"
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
                <h2 class="patudo-modal-title">Confirmação de Pagamento</h2>
            </div>

            <form novalidate @submit.prevent="pay">
                <p class="fw-bold small mb-3">{{ serviceLabel }}</p>

                <div class="d-flex justify-content-between align-items-center pb-2 mb-3 patudo-payment-divider">
                    <span class="small">Montante a pagar:</span>
                    <span class="fw-bold fs-5">{{ formattedAmount }}</span>
                </div>

                <p class="fw-bold small mb-3">Cartão de Crédito</p>

                <div class="mb-3">
                    <label class="patudo-field-label" for="card-number">Número do Cartão *</label>
                    <input
                        id="card-number"
                        :value="cardNumber"
                        type="text"
                        inputmode="numeric"
                        maxlength="19"
                        autocomplete="cc-number"
                        class="patudo-bordered-input"
                        :class="{ invalid: (submitted || cardNumberTouched) && !cardValid }"
                        :aria-invalid="(submitted || cardNumberTouched) && !cardValid"
                        :aria-describedby="(submitted || cardNumberTouched) && !cardValid ? 'card-number-error' : undefined"
                        @input="onCardInput"
                        @blur="cardNumberTouched = true"
                    />
                    <p v-if="(submitted || cardNumberTouched) && !cardValid" id="card-number-error" class="patudo-field-error" role="alert">
                        {{ cardError }}
                    </p>
                </div>

                <div class="d-flex gap-3">
                    <div class="flex-fill mb-3">
                        <label class="patudo-field-label" for="card-expiry">Data de Validade *</label>
                        <input
                            id="card-expiry"
                            :value="expiry"
                            type="text"
                            inputmode="numeric"
                            maxlength="5"
                            placeholder="MM/AA"
                            autocomplete="cc-exp"
                            class="patudo-bordered-input"
                            :class="{ invalid: (submitted || expiryTouched) && !expiryValid }"
                            :aria-invalid="(submitted || expiryTouched) && !expiryValid"
                            :aria-describedby="(submitted || expiryTouched) && !expiryValid ? 'card-expiry-error' : undefined"
                            @input="onExpiryInput"
                            @blur="expiryTouched = true"
                        />
                        <p v-if="(submitted || expiryTouched) && !expiryValid" id="card-expiry-error" class="patudo-field-error" role="alert">
                            {{ expiryError }}
                        </p>
                    </div>
                    <div class="flex-fill mb-3">
                        <label class="patudo-field-label" for="card-cvv">CVV *</label>
                        <input
                            id="card-cvv"
                            :value="cvv"
                            type="password"
                            inputmode="numeric"
                            maxlength="3"
                            autocomplete="cc-csc"
                            class="patudo-bordered-input"
                            :class="{ invalid: (submitted || cvvTouched) && !cvvValid }"
                            :aria-invalid="(submitted || cvvTouched) && !cvvValid"
                            :aria-describedby="(submitted || cvvTouched) && !cvvValid ? 'card-cvv-error' : undefined"
                            @input="onCvvInput"
                            @blur="cvvTouched = true"
                        />
                        <p v-if="(submitted || cvvTouched) && !cvvValid" id="card-cvv-error" class="patudo-field-error" role="alert">
                            {{ cvvError }}
                        </p>
                    </div>
                </div>

                <div class="patudo-payment-actions pt-2">
                    <button type="button" class="btn btn-outline-danger-secondary" :disabled="processing" @click="close">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-primary">
                        {{ processing ? 'A pagar...' : 'Pagar' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>

<style scoped>
.patudo-payment-card {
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

.patudo-payment-divider {
    border-bottom: 1px solid #d98a6c;
}

.patudo-field-label {
    display: block;
    font-size: 0.84rem;
    font-weight: 700;
    color: #231810;
    margin-bottom: 0.35rem;
}

.patudo-field-error {
    color: #dc3545;
    font-size: 0.78rem;
    margin: 0.3rem 0 0;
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

.patudo-bordered-input.invalid {
    border-color: #dc3545;
}

.patudo-payment-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
}
</style>
