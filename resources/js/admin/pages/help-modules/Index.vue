<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { index as articles } from '@/actions/App/Http/Controllers/HelpArticleController';
import { create, destroy, edit, reorder } from '@/actions/App/Http/Controllers/HelpModuleController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import ReorderArrows from '@/admin/components/ReorderArrows.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';

defineProps<{ modules: { id: number; name: string; financieroModule: string | null; articlesCount: number }[] }>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Ayuda de financiero')" />
        </template>

        <p class="mb-4 text-sm text-slate-500">{{ __('La ayuda que los usuarios de financiero leen en su menú Ayuda, agrupada por módulo. Cada usuario ve solo la ayuda de los módulos que puede abrir; la ayuda general la ven todos. Haz doble clic en un módulo para ver y editar sus artículos.') }}</p>

        <div class="mb-4 flex justify-end gap-2">
            <Link v-if="can('help.create')" :href="create.url()" class="btn-primary !px-4 !py-2 text-xs">{{ __('Nuevo módulo') }}</Link>
        </div>

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Orden') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Nombre') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Módulo de financiero') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Artículos') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(module, i) in modules" :key="module.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="openRow($event, articles.url(module.id))">
                        <td class="px-6 py-4 text-sm text-slate-500">
                            <ReorderArrows v-if="can('help.update')" :action="reorder.url()" :ids="modules.map((m) => m.id)" :index="i" />
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-900">{{ module.name }}</td>
                        <td class="px-6 py-4 text-sm text-slate-500">{{ module.financieroModule ?? __('Ayuda general (todos los usuarios)') }}</td>
                        <td class="px-6 py-4 text-sm text-slate-500">{{ module.articlesCount }}</td>
                        <td class="px-6 py-4 text-right text-sm whitespace-nowrap">
                            <Link :href="articles.url(module.id)" class="btn-icon" :title="__('Ver artículos')">
                                <AdminIcon name="list" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Ver artículos') }}</span>
                            </Link>
                            <Link v-if="can('help.update')" :href="edit.url(module.id)" class="btn-icon-edit" :title="__('Editar módulo')">
                                <AdminIcon name="pencil" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Editar módulo') }}</span>
                            </Link>
                            <button v-if="can('help.delete') && module.articlesCount === 0" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="deleteModal?.open(destroy.url(module.id))">
                                <AdminIcon name="trash" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Eliminar') }}</span>
                            </button>
                        </td>
                    </tr>
                    <tr v-if="modules.length === 0">
                        <td colspan="5" class="px-6 py-8 text-center text-sm text-slate-500">{{ __('Aún no hay módulos de ayuda.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este módulo de ayuda?')" />
    </AdminLayout>
</template>
