<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { create, destroy, edit, reorder } from '@/actions/App/Http/Controllers/ProductModuleController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import CreateLink from '@/admin/components/CreateLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import ReorderArrows from '@/admin/components/ReorderArrows.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';
import { show } from '@/routes/site/product-modules';
import CatalogIcon from '@/shared/ideal10/CatalogIcon.vue';

defineProps<{ productModules: { id: number; slug: string; name: string; iconSvg: string; iconLabel: string }[] }>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Componentes')" />
        </template>

        <CreateLink v-if="can('product-modules.create')" :href="create.url()" :label="__('Nuevo componente')" />

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Orden') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Nombre') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Icono') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Slug') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(productModule, i) in productModules" :key="productModule.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="can('product-modules.update') && openRow($event, edit.url(productModule.slug))">
                        <td class="px-6 py-4 text-sm text-slate-500">
                            <ReorderArrows v-if="can('product-modules.update')" :action="reorder.url()" :ids="productModules.map((p) => p.id)" :index="i" />
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-900">{{ productModule.name }}</td>
                        <td class="px-6 py-4 text-sm text-slate-500">
                            <span class="flex items-center gap-2">
                                <span class="icon-tile size-8"><CatalogIcon :svg="productModule.iconSvg" class="h-4 w-4" /></span>
                                {{ productModule.iconLabel }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-500">/componentes/{{ productModule.slug }}</td>
                        <td class="px-6 py-4 text-right text-sm whitespace-nowrap">
                            <a :href="show.url(productModule.slug)" target="_blank" rel="noopener" class="btn-icon" :title="__('Ver en el sitio')">
                                <AdminIcon name="arrow-up-right" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Ver en el sitio') }}</span>
                            </a>
                            <Link v-if="can('product-modules.update')" :href="edit.url(productModule.slug)" class="btn-icon-edit" :title="__('Editar')">
                                <AdminIcon name="pencil" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Editar') }}</span>
                            </Link>
                            <button v-if="can('product-modules.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="deleteModal?.open(destroy.url(productModule.slug))">
                                <AdminIcon name="trash" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Eliminar') }}</span>
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este componente?')" />
    </AdminLayout>
</template>
