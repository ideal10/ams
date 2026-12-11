<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { discard, index, publish, sendCode, update } from '@/actions/App/Http/Controllers/PrivacyPolicyController';
import BackLink from '@/admin/components/BackLink.vue';
import ConfirmWithCode from '@/admin/components/ConfirmWithCode.vue';
import MarkdownEditor from '@/admin/components/MarkdownEditor.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import type { PendingCode } from '@/admin/types/components';

// See PrivacyPolicyController::edit()
const props = defineProps<{
    content: string;
    hasDraft: boolean;
    draftUpdatedAt: string | null;
    nextNumber: number;
    datePlaceholder: string;
    /** The last version, whose text editing starts from… */
    baseNumber: number | null;
    /** …and it was withdrawn. */
    baseWithdrawn: boolean;
    /** What the publisher accepts. */
    declaration: string;
    /** The code goes to their email. */
    hasEmail: boolean;
    /** When a code was already sent. */
    pendingCode: PendingCode | null;
}>();

const form = useForm({ content: props.content, declaration: false, code: '' });
const confirming = ref(false);

const save = (): void => {
    form.put(update.url(), { preserveScroll: true });
};
const discardDraft = (): void => router.delete(discard.url());
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Editar política de datos')" />
        </template>

        <div class="mx-auto max-w-4xl">
            <BackLink :href="index.url()" />

            <p class="mb-4 rounded-xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-800">
                {{ __('«Guardar borrador» guarda el texto sin que los visitantes lo vean. «Publicar» lo convierte en la versión :number: desde ese momento es la que se muestra y la que acepta quien escribe en el formulario de contacto. Las versiones publicadas no se pueden modificar.', { number: nextNumber }) }}
            </p>

            <div class="card">
                <p v-if="hasDraft" class="mb-3 text-sm text-slate-500">{{ __('Borrador guardado el :date.', { date: draftUpdatedAt ?? '' }) }}</p>
                <p v-else-if="baseNumber && baseWithdrawn" class="mb-3 text-sm text-slate-500">{{ __('Partiendo del texto de la versión :number, que se retiró. Corrígelo y publícalo como la versión :next.', { number: baseNumber, next: nextNumber }) }}</p>
                <p v-else-if="baseNumber" class="mb-3 text-sm text-slate-500">{{ __('Partiendo del texto de la versión :number.', { number: baseNumber }) }}</p>

                <form method="POST" @submit.prevent="save">
                    <p class="mb-3 text-sm text-slate-500">
                        {{ __('La fecha de vigencia se escribe sola: donde deba ir, pon') }}
                        <code class="rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-700">{{ datePlaceholder }}</code>
                        {{ __('y al publicar se reemplaza por la fecha de publicación de esa versión.') }}
                    </p>
                    <MarkdownEditor v-model="form.content" :label="__('Texto de la política')" :heading-level="2" :error="form.errors.content" />

                    <div class="mt-6 flex flex-wrap items-center justify-end gap-3">
                        <button v-if="hasDraft" type="button" class="mr-auto text-sm font-semibold text-red-600 hover:underline" @click="discardDraft">{{ __('Descartar borrador') }}</button>
                        <button type="submit" class="btn-secondary !px-5 !py-2.5" :disabled="form.processing">{{ __('Guardar borrador') }}</button>
                        <button v-if="can('privacy-policy.publish')" type="button" class="btn-primary !px-5 !py-2.5" :disabled="form.processing" @click="confirming = true">{{ __('Publicar versión :number', { number: nextNumber }) }}</button>
                    </div>
                </form>
            </div>
        </div>

        <ConfirmWithCode
            :show="confirming" :form="form"
            :title="__('¿Publicar la versión :number?', { number: nextNumber })"
            :text="__('Reemplaza a la versión vigente en la página pública y en el formulario de contacto. Ya no se podrá modificar: los mensajes que lleguen quedarán registrados con esta versión.')"
            :declaration="declaration" :has-email="hasEmail" :pending-code="pendingCode"
            :no-email="__('Para publicar necesitas un correo en tu cuenta, donde llega el código. Agrégalo en «Mi perfil» o pídeselo a un administrador.')"
            :send-url="sendCode.url()" :submit-url="publish.url()"
            :submit-label="__('Publicar')"
            @close="confirming = false"
        />
    </AdminLayout>
</template>
