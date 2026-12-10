<!-- Componente para eliminar a conta do utilizador. Inclui confirmação e validação. -->
<!-- Component to delete the user's account. Includes confirmation and validation. -->
<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Trash2 } from '@lucide/vue';
import { useTemplateRef } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

const passwordInput = useTemplateRef('passwordInput');
</script>

<template>
    <div class="delete-account-content">
        <header class="settings-card-heading">
            <span class="settings-card-icon" aria-hidden="true">
                <Trash2 :size="22" />
            </span>
            <div>
                <h2 class="settings-card-title">Eliminar conta</h2>
                <p class="settings-card-description">
                    Elimina a tua conta e todos os respetivos dados.
                </p>
            </div>
        </header>

        <div class="password-confirmation-note delete-account-warning">
            <div class="relative space-y-0.5">
                <p class="font-medium text-destructive">Atenção</p>
                <p class="text-sm text-muted-foreground">
                    Esta ação é permanente e não pode ser anulada.
                </p>
            </div>
            <Dialog>
                <DialogTrigger as-child>
                    <button
                        type="button"
                        class="btn btn-outline-danger"
                        data-test="delete-user-button"
                    >
                        Eliminar conta
                    </button>
                </DialogTrigger>
                <DialogContent>
                    <Form
                        v-bind="ProfileController.destroy.form()"
                        reset-on-success
                        @error="() => passwordInput?.focus()"
                        :options="{
                            preserveScroll: true,
                        }"
                        class="space-y-6"
                        v-slot="{ errors, processing, reset, clearErrors }"
                    >
                        <DialogHeader class="space-y-3">
                            <DialogTitle>
                                Tens a certeza de que queres eliminar a tua
                                conta?
                            </DialogTitle>
                            <DialogDescription>
                                A eliminação da conta também elimina
                                permanentemente todos os teus dados. Introduz a
                                tua password para confirmares esta ação.
                            </DialogDescription>
                        </DialogHeader>

                        <div class="grid gap-2">
                            <Label for="password" class="sr-only">
                                Password
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                ref="passwordInput"
                                placeholder="Password atual"
                            />
                            <InputError :message="errors.password" />
                        </div>

                        <DialogFooter class="gap-2">
                            <DialogClose as-child>
                                <Button
                                    variant="secondary"
                                    @click="
                                        () => {
                                            clearErrors();
                                            reset();
                                        }
                                    "
                                >
                                    Cancelar
                                </Button>
                            </DialogClose>

                            <Button
                                type="submit"
                                variant="destructive"
                                :disabled="processing"
                                data-test="confirm-delete-user-button"
                            >
                                Eliminar conta
                            </Button>
                        </DialogFooter>
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    </div>
</template>
