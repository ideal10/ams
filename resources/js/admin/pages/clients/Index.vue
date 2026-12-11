<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { create, destroy, edit, reorder } from '@/actions/App/Http/Controllers/ClientController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import CreateLink from '@/admin/components/CreateLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import ReorderArrows from '@/admin/components/ReorderArrows.vue';
import ViewLink from '@/admin/components/ViewLink.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';
import { home } from '@/routes/site';

defineProps<{ clients: { id: number; name: string; img: string | null; extra: boolean; deleteWarning: string | null }[] }>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Clientes')" />
        </template>

        <div class="mb-4 flex items-center justify-between">
            <ViewLink :href="home.url() + '#clientes'" />
            <CreateLink v-if="can('clients.create')" :href="create.url()" :label="__('Nuevo cliente')" />
        </div>

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Orden') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Nombre') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Imagen') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Solo ticker') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(client, i) in clients" :key="client.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="can('clients.update') && openRow($event, edit.url(client.id))">
                        <td class="px-6 py-4 text-sm text-slate-500">
                            <ReorderArrows v-if="can('clients.update')" :action="reorder.url()" :ids="clients.map((c) => c.id)" :index="i" />
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-900">{{ client.name }}</td>
                        <td class="px-6 py-4"><img :src="client.img ?? undefined" :alt="client.name" class="h-8 w-8 rounded border border-slate-200 object-contain"></td>
                        <td class="px-6 py-4 text-sm text-slate-500">{{ client.extra ? __('Sí') : __('No') }}</td>
                        <td class="px-6 py-4 text-right text-sm whitespace-nowrap">
                            <Link v-if="can('clients.update')" :href="edit.url(client.id)" class="btn-icon-edit" :title="__('Editar')">
                                <AdminIcon name="pencil" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Editar') }}</span>
                            </Link>
                            <button v-if="can('clients.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="deleteModal?.open(destroy.url(client.id), client.deleteWarning)">
                                <AdminIcon name="trash" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Eliminar') }}</span>
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este cliente?')" />
    </AdminLayout>
</template>
