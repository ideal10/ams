<script setup lang="ts">
/**
 * "Generar clave temporal", confirmed first since the user's current
 * password stops working right away. open(user, url): `url` is where the
 * users page posts the reset (its reset-password route); the result (the
 * new password) shows in TemporaryPasswordModal.
 */
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import Checkbox from '@/admin/components/form/Checkbox.vue';
import Modal from '@/admin/components/Modal.vue';
import type { ResetPasswordTarget } from '@/admin/types/components';

const user = ref<ResetPasswordTarget | null>(null);
const action = ref('');
const show = ref(false);
const byEmail = ref(true);
const processing = ref(false);

function open(target: ResetPasswordTarget, url: string): void {
    user.value = target;
    action.value = url;
    byEmail.value = true;
    show.value = true;
}

function submit(): void {
    router.post(action.value, { send_email: byEmail.value }, {
        onStart: () => (processing.value = true),
        onFinish: () => {
            processing.value = false;
            show.value = false;
        },
    });
}

defineExpose({ open });
</script>

<template>
    <Modal :show="show" max-width="md" @close="show = false">
        <div v-if="user" class="p-6 text-center">
            <div class="icon-tile mx-auto mb-4 h-12 w-12 bg-amber-100 text-amber-700">
                <AdminIcon name="key" class="h-6 w-6" />
            </div>
            <h3 class="mb-1 text-lg font-semibold text-slate-900">{{ __('¿Generar una clave temporal?') }}</h3>
            <p class="mb-5 text-sm text-slate-500">{{ __('La contraseña actual de :name dejará de funcionar.', { name: user.name }) }}</p>
            <label v-if="user.email" class="mb-5 flex items-center justify-center gap-2 text-sm font-medium text-slate-700">
                <Checkbox v-model="byEmail" />
                {{ __('Enviarle la clave temporal a :email', { email: user.email }) }}
            </label>
            <div class="flex justify-center gap-3">
                <button type="button" class="btn-secondary !px-4 !py-2 text-sm" @click="show = false">{{ __('Cancelar') }}</button>
                <button type="button" class="btn-primary !px-4 !py-2 text-sm" :disabled="processing" @click="submit">{{ __('Generar') }}</button>
            </div>
        </div>
    </Modal>
</template>
