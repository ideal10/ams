<script setup lang="ts">
/**
 * The dialog that confirms an action on the data policy (publishing a
 * version, withdrawing the one in force) with a declaration and a 6-digit
 * code sent to the person's email.
 *
 * `form` is the page's useForm(), with `declaration` and `code` besides
 * whatever the action sends; the default slot adds fields before the
 * declaration (e.g. the reason for a withdrawal), and `check` checks them
 * before sending. "Enviarme el código" waits a minute between codes (the
 * server enforces it too). The confirm button is always clickable and says
 * what is missing; the server checks it all again.
 */
import type { InertiaForm } from '@inertiajs/vue3';
import { onBeforeUnmount, ref, watch } from 'vue';
import Modal from '@/admin/components/Modal.vue';
import { useTrans } from '@/admin/lib/i18n';
import type { PendingCode } from '@/admin/types/components';

/**
 * What the dialog uses of the page's form, whatever else that form sends
 * (method syntax, so a form with more fields fits).
 */
interface CodeForm extends Pick<InertiaForm<{ declaration: boolean; code: string }>, 'declaration' | 'code' | 'errors' | 'hasErrors' | 'processing'> {
    clearErrors(...fields: string[]): unknown;
    setError(field: string, value: string): unknown;
    post(url: string, options?: { preserveScroll?: boolean; preserveState?: boolean; onSuccess?: () => void }): unknown;
}

const props = withDefaults(defineProps<{
    show?: boolean;
    form: CodeForm;
    title: string;
    text?: string;
    declaration: string;
    hasEmail?: boolean;
    /** Why it can't be done without an email. */
    noEmail: string;
    /** When a code was already sent. */
    pendingCode?: PendingCode | null;
    sendUrl: string;
    submitUrl: string;
    submitLabel: string;
    /** Red confirm button (withdrawing). */
    danger?: boolean;
    /** Extra checks: sets errors on the form, returns nothing. */
    check?: (form: CodeForm) => void;
    /** Form fields of the slot, cleared on close. */
    extraErrors?: string[];
}>(), { show: false, hasEmail: false, pendingCode: null, danger: false, extraErrors: () => [] });
const emit = defineEmits<{ close: [] }>();

const __ = useTrans();

const resendIn = ref(0);
let ticker: ReturnType<typeof setInterval> | undefined;
watch(() => props.pendingCode?.resendIn, (seconds) => {
    clearInterval(ticker);
    resendIn.value = seconds ?? 0;
    ticker = setInterval(() => (resendIn.value > 0 ? resendIn.value-- : clearInterval(ticker)), 1000);
}, { immediate: true });
onBeforeUnmount(() => clearInterval(ticker));

function sendCode(): void {
    props.form.post(props.sendUrl, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            props.form.code = '';
        },
    });
}

function submit(): void {
    const form = props.form;
    form.clearErrors('declaration', 'code', ...props.extraErrors);
    props.check?.(form);

    if (!form.declaration) {
        form.setError('declaration', __('Debes aceptar la declaración para continuar.'));
    }

    if (!props.pendingCode) {
        form.setError('code', __('Primero pide el código con «Enviarme el código».'));
    } else if (!form.code.trim()) {
        form.setError('code', __('Escribe el código que te llegó al correo.'));
    } else if (!/^\d{6}$/.test(form.code.replace(/\D/g, ''))) {
        form.setError('code', __('El código tiene 6 números.'));
    }

    if (form.hasErrors) {
        return;
    }

    form.post(props.submitUrl, { preserveScroll: true, preserveState: true });
}

function close(): void {
    props.form.clearErrors('declaration', 'code', ...props.extraErrors);
    emit('close');
}
</script>

<template>
    <Modal :show="show" max-width="md" @close="close">
        <form class="p-6" @submit.prevent="submit">
            <h3 class="text-lg font-semibold text-slate-900">{{ title }}</h3>
            <p v-if="text" class="mt-2 text-sm text-slate-500">{{ text }}</p>

            <slot />

            <label class="mt-5 flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700">
                <input v-model="form.declaration" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500" @change="form.clearErrors('declaration')">
                <span>{{ declaration }}</span>
            </label>
            <p v-if="form.errors.declaration" class="mt-2 text-sm text-red-600" role="alert">{{ form.errors.declaration }}</p>

            <div class="mt-5">
                <p class="text-sm font-semibold text-slate-800">{{ __('Confirma con un código') }}</p>
                <p v-if="!hasEmail" class="mt-1 text-sm text-amber-700">{{ noEmail }}</p>
                <template v-else>
                    <p v-if="pendingCode" class="mt-1 text-sm text-slate-500">{{ __('Te enviamos un código a :email. Vence a las :time.', { email: pendingCode.email, time: pendingCode.expiresAt }) }}</p>
                    <p v-else class="mt-1 text-sm text-slate-500">{{ __('Te enviaremos un código de 6 números a tu correo.') }}</p>

                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <input v-if="pendingCode" v-model="form.code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="7" :placeholder="__('Código')" :aria-label="__('Código')"
                               :aria-invalid="form.errors.code ? 'true' : 'false'"
                               :class="['field-input !w-36 text-center font-mono text-lg tracking-[0.3em]', form.errors.code && '!border-red-300']"
                               @input="form.clearErrors('code')">
                        <button type="button" class="text-sm font-semibold text-emerald-700 hover:underline disabled:cursor-not-allowed disabled:text-slate-400 disabled:no-underline" :disabled="form.processing || resendIn > 0" @click="sendCode">
                            <template v-if="!pendingCode">{{ __('Enviarme el código') }}</template>
                            <template v-else-if="resendIn > 0">{{ __('Enviar otro código (:seconds s)', { seconds: resendIn }) }}</template>
                            <template v-else>{{ __('Enviar otro código') }}</template>
                        </button>
                    </div>
                </template>
                <p v-if="form.errors.code" class="mt-2 text-sm text-red-600" role="alert">{{ form.errors.code }}</p>
                <p v-if="(form.errors as Record<string, string | undefined>).content" class="mt-2 text-sm text-red-600" role="alert">{{ (form.errors as Record<string, string | undefined>).content }}</p>
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <button type="button" class="btn-secondary !px-4 !py-2 text-sm" @click="close">{{ __('Cancelar') }}</button>
                <button type="submit" :class="[danger ? 'btn-danger' : 'btn-primary', '!px-4 !py-2 text-sm']" :disabled="form.processing">{{ submitLabel }}</button>
            </div>
        </form>
    </Modal>
</template>
