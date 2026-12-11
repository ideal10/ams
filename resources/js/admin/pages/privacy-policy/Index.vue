<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { discard, edit, sendWithdrawCode, show, withdraw } from '@/actions/App/Http/Controllers/PrivacyPolicyController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import ConfirmWithCode from '@/admin/components/ConfirmWithCode.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import ViewLink from '@/admin/components/ViewLink.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { useTrans } from '@/admin/lib/i18n';
import type { PendingCode, PolicyLifetimeData } from '@/admin/types/components';
import { privacyPolicy } from '@/routes/site';

// See PrivacyPolicyController::index()
defineProps<{
    current: PolicyLifetimeData | null;
    draft: { updatedAt: string | null; differs: boolean } | null;
    versions: (PolicyLifetimeData & { id: number; accepted: number })[];
    /** The last version, when it was withdrawn and nothing replaced it. */
    withdrawn: PolicyLifetimeData | null;
    withdrawalDeclaration: string;
    hasEmail: boolean;
    pendingCode: PendingCode | null;
}>();

const __ = useTrans();
const discardDraft = (): void => router.delete(discard.url());

// "Retirar": the version stays in the history; the Site is left without a policy.
const withdrawing = ref(false);
const withdrawal = useForm({ reason: '', declaration: false, code: '' });
const checkReason = (): void => {
    if (!withdrawal.reason.trim()) {
        withdrawal.setError('reason', __('Escribe el motivo del retiro.'));
    }
};
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Política de datos')" />
        </template>

        <div class="mb-4 flex items-center justify-between gap-3">
            <ViewLink v-if="current" :href="privacyPolicy.url()" />
            <span v-else></span>
            <Link v-if="can('privacy-policy.update')" :href="edit.url()" class="btn-primary !px-4 !py-2 text-sm">
                <AdminIcon name="pencil" class="h-4 w-4" />
                {{ draft ? __('Seguir editando el borrador') : __('Editar política') }}
            </Link>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="card">
                <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Versión vigente') }}</p>
                <template v-if="current">
                    <p class="mt-2 text-2xl font-bold text-slate-900">{{ __('Versión :number', { number: current.number }) }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Publicada el :date por :name', { date: current.publishedAt, name: current.publishedBy ?? '—' }) }}</p>
                    <button v-if="can('privacy-policy.publish')" type="button" class="mt-3 text-sm font-semibold text-red-600 hover:underline" @click="withdrawing = true">{{ __('Retirar esta versión') }}</button>
                </template>
                <template v-else-if="withdrawn">
                    <p class="mt-2 font-semibold text-red-700">{{ __('La versión :number se retiró. No hay política vigente.', { number: withdrawn.number }) }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Retirada el :date por :name. Motivo: :reason', { date: withdrawn.withdrawnAt ?? '', name: withdrawn.withdrawnBy ?? '—', reason: withdrawn.withdrawalReason ?? '' }) }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('El formulario de contacto está cerrado hasta que se publique una nueva versión.') }}</p>
                </template>
                <template v-else>
                    <p class="mt-2 font-semibold text-amber-700">{{ __('Todavía no hay una política publicada.') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('El formulario de contacto está cerrado hasta que se publique, porque la Ley 1581 de 2012 exige pedir la autorización de datos.') }}</p>
                </template>
            </div>

            <div class="card">
                <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Borrador') }}</p>
                <template v-if="draft">
                    <p class="mt-2 font-semibold text-slate-900">{{ draft.differs ? __('Hay cambios sin publicar') : __('Igual a la versión vigente') }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Guardado el :date. Los visitantes no lo ven hasta que se publique.', { date: draft.updatedAt ?? '' }) }}</p>
                    <button v-if="can('privacy-policy.update')" type="button" class="mt-3 text-sm font-semibold text-red-600 hover:underline" @click="discardDraft">{{ __('Descartar borrador') }}</button>
                </template>
                <p v-else-if="withdrawn" class="mt-2 text-sm text-slate-500">{{ __('No hay borrador. Al editar se parte del texto de la versión retirada, para corregirlo y publicarlo de nuevo.') }}</p>
                <p v-else class="mt-2 text-sm text-slate-500">{{ __('No hay borrador. Al editar se parte del texto de la versión vigente.') }}</p>
            </div>
        </div>

        <h2 class="mt-8 mb-2 px-1 text-sm font-bold text-slate-500">{{ __('Historial de versiones') }}</h2>
        <div v-if="!versions.length" class="card text-sm text-slate-500">{{ __('Aún no se ha publicado ninguna versión.') }}</div>
        <div v-else class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Versión') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Vigencia') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Publicada por') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Mensajes que la aceptaron') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="version in versions" :key="version.id" class="hover:bg-emerald-50/40">
                        <td class="px-6 py-4 text-sm font-semibold text-slate-900">
                            v{{ version.number }}
                            <span v-if="version.isCurrent" class="ml-2 rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">{{ __('Vigente') }}</span>
                            <span v-else-if="version.withdrawnAt" class="ml-2 rounded-full bg-red-50 px-2 py-0.5 text-xs font-semibold text-red-700 ring-1 ring-red-200">{{ __('Retirada') }}</span>
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-600">
                            {{ __('Desde :date', { date: version.publishedAt }) }}
                            <template v-if="version.withdrawnAt"><br>{{ __('Hasta :date (retirada por :name)', { date: version.withdrawnAt, name: version.withdrawnBy ?? '—' }) }}</template>
                            <template v-else-if="version.replacedAt"><br>{{ __('Hasta :date (reemplazada por v:number)', { date: version.replacedAt, number: version.replacedBy ?? '' }) }}</template>
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-500">{{ version.publishedBy ?? '—' }}</td>
                        <td class="px-6 py-4 text-sm text-slate-500">{{ version.accepted }}</td>
                        <td class="px-6 py-4 text-right text-sm">
                            <Link :href="show.url(version.id)" class="font-semibold text-emerald-700 hover:underline">{{ __('Ver texto') }}</Link>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <ConfirmWithCode
            v-if="current"
            :show="withdrawing" :form="withdrawal"
            :title="__('¿Retirar la versión :number?', { number: current.number })"
            :text="__('No se borra: queda en el historial y como prueba de lo que aceptaron los mensajes anteriores. Pero desde ese momento no habrá política vigente, la página pública de la política dejará de mostrarse y el formulario de contacto quedará cerrado hasta que se publique una nueva versión.')"
            :declaration="withdrawalDeclaration" :has-email="hasEmail" :pending-code="pendingCode"
            :no-email="__('Para retirarla necesitas un correo en tu cuenta, donde llega el código. Agrégalo en «Mi perfil» o pídeselo a un administrador.')"
            :send-url="sendWithdrawCode.url()" :submit-url="withdraw.url()"
            :submit-label="__('Retirar')" danger :check="checkReason" :extra-errors="['reason']"
            @close="withdrawing = false"
        >
            <label for="withdrawal-reason" class="mt-5 block text-sm font-semibold text-slate-800">{{ __('Motivo del retiro') }}</label>
            <textarea id="withdrawal-reason" v-model="withdrawal.reason" rows="3" maxlength="1000" class="field-input mt-1 text-sm" :placeholder="__('Por ejemplo: se publicó con un error en los datos del responsable.')" @input="withdrawal.clearErrors('reason')"></textarea>
            <p v-if="withdrawal.errors.reason" class="mt-2 text-sm text-red-600" role="alert">{{ withdrawal.errors.reason }}</p>
        </ConfirmWithCode>
    </AdminLayout>
</template>
