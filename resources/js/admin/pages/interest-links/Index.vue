<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { create, destroy, edit, reorder, sortByTitle, toggle as toggleRoute } from '@/actions/App/Http/Controllers/InterestLinkController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import CreateLink from '@/admin/components/CreateLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import ReorderArrows from '@/admin/components/ReorderArrows.vue';
import ViewLink from '@/admin/components/ViewLink.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';
import { index as siteLinks } from '@/routes/site/interest-links';

interface LinkRow {
    id: number;
    title: string;
    isFile: boolean;
    active: boolean;
}

defineProps<{ links: LinkRow[] }>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);

function sort(direction: 'asc' | 'desc'): void {
    router.post(sortByTitle.url(), { direction }, { preserveScroll: true });
}

function toggle(link: LinkRow): void {
    router.patch(toggleRoute.url(link.id), {}, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Enlaces de interés')" />
        </template>

        <div class="mb-4 flex items-center justify-between">
            <ViewLink :href="siteLinks.url()" />
            <CreateLink v-if="can('interest-links.create')" :href="create.url()" :label="__('Nuevo enlace')" />
        </div>

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Orden') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">
                            <div class="flex items-center gap-1">
                                {{ __('Título') }}
                                <form v-if="can('interest-links.update')" method="POST" @submit.prevent="sort('asc')">
                                    <button type="submit" class="btn-icon" :title="__('Ordenar A-Z')">▲</button>
                                </form>
                                <form v-if="can('interest-links.update')" method="POST" @submit.prevent="sort('desc')">
                                    <button type="submit" class="btn-icon" :title="__('Ordenar Z-A')">▼</button>
                                </form>
                            </div>
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Tipo') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Activo') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(link, i) in links" :key="link.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="can('interest-links.update') && openRow($event, edit.url(link.id))">
                        <td class="px-6 py-4 text-sm text-slate-500">
                            <ReorderArrows v-if="can('interest-links.update')" :action="reorder.url()" :ids="links.map((l) => l.id)" :index="i" />
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-900 max-w-xs truncate">{{ link.title }}</td>
                        <td class="px-6 py-4 text-sm text-slate-500">{{ link.isFile ? __('Archivo') : __('Externo') }}</td>
                        <td class="px-6 py-4 text-sm">
                            <form method="POST" @submit.prevent="toggle(link)">
                                <button type="submit" :disabled="!can('interest-links.update')" class="disabled:cursor-default" :class="[link.active ? 'text-emerald-700' : 'text-slate-400', 'font-semibold']">
                                    {{ link.active ? __('Sí') : __('No') }}
                                </button>
                            </form>
                        </td>
                        <td class="px-6 py-4 text-right text-sm whitespace-nowrap">
                            <Link v-if="can('interest-links.update')" :href="edit.url(link.id)" class="btn-icon-edit" :title="__('Editar')">
                                <AdminIcon name="pencil" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Editar') }}</span>
                            </Link>
                            <button v-if="can('interest-links.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="deleteModal?.open(destroy.url(link.id))">
                                <AdminIcon name="trash" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Eliminar') }}</span>
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este enlace?')" />
    </AdminLayout>
</template>
