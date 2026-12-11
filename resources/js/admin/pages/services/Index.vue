<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { create, destroy, edit, reorder } from '@/actions/App/Http/Controllers/ServiceController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import CreateLink from '@/admin/components/CreateLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import ReorderArrows from '@/admin/components/ReorderArrows.vue';
import ViewLink from '@/admin/components/ViewLink.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';
import { home } from '@/routes/site';
import CatalogIcon from '@/shared/ideal10/CatalogIcon.vue';

defineProps<{ services: { id: number; name: string; iconSvg: string; iconLabel: string }[] }>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Servicios')" />
        </template>

        <div class="mb-4 flex items-center justify-between">
            <ViewLink :href="home.url() + '#servicios'" />
            <CreateLink v-if="can('services.create')" :href="create.url()" :label="__('Nuevo servicio')" />
        </div>

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Orden') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Nombre') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Icono') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(service, i) in services" :key="service.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="can('services.update') && openRow($event, edit.url(service.id))">
                        <td class="px-6 py-4 text-sm text-slate-500">
                            <ReorderArrows v-if="can('services.update')" :action="reorder.url()" :ids="services.map((s) => s.id)" :index="i" />
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-900">{{ service.name }}</td>
                        <td class="px-6 py-4 text-sm text-slate-500">
                            <span class="flex items-center gap-2">
                                <span class="icon-tile size-8"><CatalogIcon :svg="service.iconSvg" class="h-4 w-4" /></span>
                                {{ service.iconLabel }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-right text-sm whitespace-nowrap">
                            <Link v-if="can('services.update')" :href="edit.url(service.id)" class="btn-icon-edit" :title="__('Editar')">
                                <AdminIcon name="pencil" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Editar') }}</span>
                            </Link>
                            <button v-if="can('services.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="deleteModal?.open(destroy.url(service.id))">
                                <AdminIcon name="trash" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Eliminar') }}</span>
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este servicio?')" />
    </AdminLayout>
</template>
