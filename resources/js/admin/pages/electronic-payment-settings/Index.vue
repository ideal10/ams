<script setup lang="ts">
/**
 * Integraciones → Pagos electrónicos: the gateways (eCollect, Wompi) of
 * every tenant, kept centrally (and copied into each tenant's database).
 */
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { create, destroy, edit } from '@/actions/App/Http/Controllers/ElectronicPaymentSettingController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import CreateLink from '@/admin/components/CreateLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';

interface Setting {
    id: number;
    tenant_id: string;
    tenant: { id: string; name: string };
    type: string;
    is_active: boolean;
    test_mode: boolean;
    created_at: string | null;
}

defineProps<{
    settings: Setting[];
}>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);
const gateways: Record<string, string> = { ecollect: 'eCollect', wompi: 'Wompi' };
const dateFormat = new Intl.DateTimeFormat('es-CO', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'America/Bogota' });
const created = (setting: Setting): string => (setting.created_at ? dateFormat.format(new Date(setting.created_at)) : '—');
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Pagos electrónicos')" />
        </template>

        <CreateLink v-if="can('electronic-payment-settings.create')" :href="create.url()" :label="__('Nueva configuración')" />

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Tenant') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Pasarela') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Estado') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Creada') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="setting in settings" :key="setting.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="can('electronic-payment-settings.update') && openRow($event, edit.url(setting.id))">
                        <td class="px-6 py-4 text-sm text-slate-900">{{ setting.tenant.name }}</td>
                        <td class="px-6 py-4 text-sm text-slate-900">{{ gateways[setting.type] ?? setting.type }}</td>
                        <td class="px-6 py-4 text-sm">
                            <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', setting.is_active ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : 'bg-slate-100 text-slate-600']">{{ setting.is_active ? __('Activa') : __('Inactiva') }}</span>
                            <span v-if="setting.test_mode" class="ml-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800 ring-1 ring-amber-200">{{ __('Pruebas') }}</span>
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-500 tabular-nums">{{ created(setting) }}</td>
                        <td class="px-6 py-4 text-right text-sm whitespace-nowrap">
                            <Link v-if="can('electronic-payment-settings.update')" :href="edit.url(setting.id)" class="btn-icon-edit" :title="__('Editar')">
                                <AdminIcon name="pencil" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Editar') }}</span>
                            </Link>
                            <button v-if="can('electronic-payment-settings.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="deleteModal?.open(destroy.url(setting.id))">
                                <AdminIcon name="trash" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Eliminar') }}</span>
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!settings.length">
                        <td colspan="5" class="px-6 py-10 text-center text-sm text-slate-500">{{ __('Todavía no hay configuraciones de pagos.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar esta configuración de pagos?')" :text="__('La entidad deja de recibir pagos por esta pasarela. Esta acción no se puede deshacer.')" />
    </AdminLayout>
</template>
