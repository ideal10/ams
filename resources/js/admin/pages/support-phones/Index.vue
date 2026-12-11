<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { create, destroy, edit, reorder, toggle as toggleRoute } from '@/actions/App/Http/Controllers/SupportPhoneController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import CreateLink from '@/admin/components/CreateLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import ReorderArrows from '@/admin/components/ReorderArrows.vue';
import ViewLink from '@/admin/components/ViewLink.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';
import { contact } from '@/routes/site';

interface PhoneRow {
    id: number;
    number: string;
    isWhatsapp: boolean;
    active: boolean;
}

defineProps<{ phones: PhoneRow[] }>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);

function toggle(phone: PhoneRow): void {
    router.patch(toggleRoute.url(phone.id), {}, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Teléfonos de contacto')" />
        </template>

        <div class="mb-4 flex items-center justify-between">
            <ViewLink :href="contact.url()" />
            <CreateLink v-if="can('support-phones.create')" :href="create.url()" :label="__('Nuevo número')" />
        </div>

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Orden') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Número') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Tipo') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Activo') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(phone, i) in phones" :key="phone.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="can('support-phones.update') && openRow($event, edit.url(phone.id))">
                        <td class="px-6 py-4 text-sm text-slate-500">
                            <ReorderArrows v-if="can('support-phones.update')" :action="reorder.url()" :ids="phones.map((p) => p.id)" :index="i" />
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-900">{{ phone.number }}</td>
                        <td class="px-6 py-4 text-sm text-slate-500">{{ phone.isWhatsapp ? 'WhatsApp' : __('Llamada') }}</td>
                        <td class="px-6 py-4 text-sm">
                            <form method="POST" @submit.prevent="toggle(phone)">
                                <button type="submit" :disabled="!can('support-phones.update')" class="disabled:cursor-default" :class="[phone.active ? 'text-emerald-700' : 'text-slate-400', 'font-semibold']">
                                    {{ phone.active ? __('Sí') : __('No') }}
                                </button>
                            </form>
                        </td>
                        <td class="px-6 py-4 text-right text-sm whitespace-nowrap">
                            <Link v-if="can('support-phones.update')" :href="edit.url(phone.id)" class="btn-icon-edit" :title="__('Editar')">
                                <AdminIcon name="pencil" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Editar') }}</span>
                            </Link>
                            <button v-if="can('support-phones.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="deleteModal?.open(destroy.url(phone.id))">
                                <AdminIcon name="trash" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Eliminar') }}</span>
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este número?')" />
    </AdminLayout>
</template>
