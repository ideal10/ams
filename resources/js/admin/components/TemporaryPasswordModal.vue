<script setup lang="ts">
/**
 * Shown once, after creating a user or generating a new temporary password
 * for one (the `temporaryPassword` flash): the credentials to hand over,
 * with a button that copies them as a ready-to-send message.
 */
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import Modal from '@/admin/components/Modal.vue';
import { useTrans } from '@/admin/lib/i18n';
import type { AdminPageProps, TemporaryPasswordFlash } from '@/admin/types/AdminPageProps';

const __ = useTrans();
const page = usePage<AdminPageProps>();

const credentials = ref<TemporaryPasswordFlash | null>(null);
const show = ref(false);
const copied = ref(false);

watch(() => page.props.temporaryPassword, (value) => {
    if (!value) {
        return;
    }

    credentials.value = value;
    copied.value = false;
    show.value = true;
}, { immediate: true });

const message = computed(() => credentials.value && [
    __('Usuario: :username', { username: credentials.value.username }),
    __('Clave temporal: :password', { password: credentials.value.password }),
    __('Al entrar por primera vez te pedirá cambiarla.'),
].join('\n'));

async function copy(): Promise<void> {
    const text = message.value ?? '';

    try {
        await navigator.clipboard.writeText(text);
    } catch {
        // No clipboard API (plain http): fall back to a hidden textarea.
        const area = Object.assign(document.createElement('textarea'), { value: text });
        document.body.append(area);
        area.select();
        document.execCommand('copy');
        area.remove();
    }

    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}
</script>

<template>
    <Modal :show="show" max-width="md" @close="show = false">
        <div v-if="credentials" class="p-6 sm:p-8">
            <div class="icon-tile mx-auto mb-4 h-14 w-14 rounded-2xl">
                <AdminIcon name="key" class="h-7 w-7" />
            </div>

            <h3 class="text-center text-lg font-semibold text-slate-900">{{ __('Clave temporal lista') }}</h3>
            <p class="mt-1 text-center text-sm text-slate-500">
                {{ __('Entrégale estos datos a :name. Al entrar por primera vez tendrá que elegir su propia contraseña.', { name: credentials.name }) }}
            </p>

            <dl class="mt-6 divide-y divide-emerald-100 rounded-2xl border border-emerald-100 bg-emerald-50/60">
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Usuario') }}</dt>
                    <dd class="font-mono text-base text-slate-900">{{ credentials.username }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 px-4 py-3">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Clave temporal') }}</dt>
                    <dd id="temporary-password" class="select-all font-mono text-xl font-semibold tracking-wider text-slate-900">{{ credentials.password }}</dd>
                </div>
            </dl>

            <p v-if="credentials.emailed === true" class="mt-4 flex items-center gap-2 rounded-xl border border-emerald-100 bg-emerald-50 p-3 text-sm text-emerald-800">
                <AdminIcon name="check" class="h-4 w-4 shrink-0" />
                {{ __('También se la enviamos a :email.', { email: credentials.email }) }}
            </p>
            <p v-else-if="credentials.emailed === false" class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800" role="alert">
                {{ __('No se pudo enviar el correo a :email. Entrégale la clave por otro medio.', { email: credentials.email }) }}
            </p>

            <p class="mt-3 text-center text-xs text-slate-400">{{ __('Por seguridad no se volverá a mostrar.') }}</p>

            <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-center">
                <button type="button" class="btn-secondary !px-4 !py-2 text-sm" @click="show = false">{{ __('Cerrar') }}</button>
                <button type="button" class="btn-primary !px-4 !py-2 text-sm" @click="copy">
                    <AdminIcon :name="copied ? 'check' : 'document-duplicate'" class="h-4 w-4" />
                    {{ copied ? __('¡Copiado!') : __('Copiar datos') }}
                </button>
            </div>
        </div>
    </Modal>
</template>
