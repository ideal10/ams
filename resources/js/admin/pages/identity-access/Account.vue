<script setup lang="ts">
/**
 * One IDEAL.10 account: its Financiero users, which can be taken away, and
 * its ID number, which only changes here.
 */
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { index, show, unlink, updateNumber } from '@/actions/App/Http/Controllers/IdentityAccessController';
import BackLink from '@/admin/components/BackLink.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import TextArea from '@/admin/components/form/TextArea.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import Modal from '@/admin/components/Modal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { type AccessRequestRow, type AccountRow, STATUS_LABELS } from '@/admin/types/identity-access';

interface LinkRow {
    id: number;
    entity: string;
    username: string;
    name: string;
    number: string;
    active: boolean;
    linkedAt: string | null;
    byPassword: boolean;
}

const props = defineProps<{ account: AccountRow; links: LinkRow[]; requests: AccessRequestRow[] }>();

const undoing = ref<LinkRow | null>(null);
const undo = useForm({ reason: '' });
const number = useForm({ document_number: props.account.number ?? '' });

function submitUndo(): void {
    if (undoing.value) {
        undo.delete(unlink.url(undoing.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                undoing.value = null;
                undo.reset();
            },
        });
    }
}

const saveNumber = (): void => number.patch(updateNumber.url(props.account.id), { preserveScroll: true });
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="account.name || account.email" />
        </template>

        <BackLink :href="index.url()" />

        <div class="grid gap-6 lg:grid-cols-[20rem_1fr]">
            <div class="space-y-4">
                <dl class="card space-y-3 text-sm">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Correo') }}</dt>
                        <dd class="mt-0.5 break-all text-slate-900">{{ account.email }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Número de identificación') }}</dt>
                        <dd class="mt-0.5 tabular-nums text-slate-900">{{ account.number ?? __('Sin número') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Estado') }}</dt>
                        <dd class="mt-0.5 text-slate-900">{{ account.active ? __('Activa') : __('Inactiva') }}<template v-if="account.support"> · {{ __('Cuenta de soporte: entra a todas las entidades') }}</template></dd>
                        <dd class="text-slate-500">{{ __('Creada el :date', { date: account.createdAt }) }}</dd>
                    </div>
                </dl>

                <form v-if="!account.support && can('identity-access.update')" class="card text-sm" @submit.prevent="saveNumber">
                    <InputLabel for="document_number" :value="__('Corregir el número')" />
                    <p v-if="links.length" class="text-slate-500">{{ __('Para cambiarlo, deshaz primero sus vínculos.') }}</p>
                    <template v-else>
                        <TextInput id="document_number" v-model="number.document_number" maxlength="20" required />
                        <InputError class="mt-2" :message="number.errors.document_number" />
                        <button type="submit" class="btn-primary mt-3 !px-4 !py-2" :disabled="number.processing">{{ __('Guardar') }}</button>
                    </template>
                </form>
            </div>

            <div class="min-w-0 space-y-6">
                <section>
                    <h2 class="mb-3 text-sm font-bold text-slate-900">{{ __('Entidades vinculadas') }}</h2>
                    <p v-if="!links.length" class="card text-sm text-slate-500">{{ __('Sin entidades vinculadas') }}</p>
                    <ul v-else class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                        <li v-for="link in links" :key="link.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 text-sm">
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-900">{{ link.entity }}</p>
                                <p class="text-slate-600">{{ link.username }} · {{ link.name }} · {{ link.number || __('Sin número') }}</p>
                                <p class="text-slate-500">{{ link.linkedAt }} · {{ link.byPassword ? __('Con su contraseña') : __('Aprobado') }}</p>
                                <p v-if="!link.active" class="text-red-700">{{ __('Inactivo en Financiero') }}</p>
                            </div>
                            <button v-if="can('identity-access.update')" type="button" class="btn-secondary !px-4 !py-2" @click="undoing = link">{{ __('Deshacer') }}</button>
                        </li>
                    </ul>
                </section>

                <section v-if="requests.length">
                    <h2 class="mb-3 text-sm font-bold text-slate-900">{{ __('Solicitudes') }}</h2>
                    <ul class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                        <li v-for="request in requests" :key="request.id" class="flex flex-wrap justify-between gap-3 px-5 py-4 text-sm">
                            <Link :href="show.url(request.id)" class="font-semibold text-slate-900 hover:underline">{{ request.entity }}</Link>
                            <span class="text-slate-500">{{ __(STATUS_LABELS[request.status]) }} · {{ request.createdAt }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <Modal :show="undoing !== null" max-width="lg" focusable @close="undoing = null">
            <form v-if="undoing" class="p-6" @submit.prevent="submitUndo">
                <h3 class="text-lg font-semibold text-slate-900">{{ __('¿Deshacer el vínculo con :entity?', { entity: undoing.entity }) }}</h3>
                <p class="mt-2 text-sm text-slate-600">{{ __('Si el vínculo se hizo con la contraseña, pide primero a la entidad que la cambie en Usuarios: si no, la misma persona puede volver a vincularlo. Una sesión de Financiero ya abierta sigue abierta: para cortarla, la entidad debe desactivar el usuario.') }}</p>
                <InputLabel for="undo-reason" class="mt-4" :value="__('Motivo')" />
                <TextArea id="undo-reason" v-model="undo.reason" rows="2" maxlength="300" required />
                <InputError class="mt-2" :message="undo.errors.reason" />
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" class="btn-secondary !px-4 !py-2" @click="undoing = null">{{ __('Cancelar') }}</button>
                    <button type="submit" class="btn-primary !px-4 !py-2" :disabled="undo.processing">{{ __('Deshacer') }}</button>
                </div>
            </form>
        </Modal>
    </AdminLayout>
</template>
