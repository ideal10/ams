<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { create, destroy, edit } from '@/actions/App/Http/Controllers/PublicationController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import CreateLink from '@/admin/components/CreateLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';
import { useTrans } from '@/admin/lib/i18n';

interface PublicationRow {
    id: number;
    title: string;
    startsOn: string;
    endsOn: string | null;
    importance: 'normal' | 'important' | 'urgent';
    status: 'active' | 'scheduled' | 'expired';
}

// The general publications every entity sees on Financiero's home page.
defineProps<{ publications: PublicationRow[] }>();

const __ = useTrans();
const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);

const importances = {
    important: { label: 'Importante', class: 'bg-amber-100 text-amber-700' },
    urgent: { label: 'Urgente', class: 'bg-red-100 text-red-700' },
};

const statuses = {
    active: { label: 'Vigente', class: 'bg-emerald-100 text-emerald-700' },
    scheduled: { label: 'Programada', class: 'bg-sky-100 text-sky-700' },
    expired: { label: 'Vencida', class: 'bg-slate-100 text-slate-500' },
};
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Publicaciones de financiero')" />
        </template>

        <p class="mb-4 text-sm text-slate-500">{{ __('Las publicaciones generales que todas las entidades ven en el inicio de financiero, junto a las que cada entidad crea. Se muestran entre su fecha de publicación y la de fin.') }}</p>

        <CreateLink v-if="can('publications.create')" :href="create.url()" :label="__('Nueva publicación')" />

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Título') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Publicación') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Fin') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Estado') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="publication in publications" :key="publication.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="can('publications.update') && openRow($event, edit.url(publication.id))">
                        <td class="max-w-xs truncate px-6 py-4 text-sm text-slate-900">
                            <span v-if="publication.importance !== 'normal'" class="me-2 rounded-full px-2 py-0.5 text-xs font-semibold" :class="importances[publication.importance].class">{{ __(importances[publication.importance].label) }}</span>
                            {{ publication.title }}
                        </td>
                        <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-500">{{ publication.startsOn }}</td>
                        <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-500">{{ publication.endsOn ?? __('Sin fin') }}</td>
                        <td class="px-6 py-4 text-sm">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="statuses[publication.status].class">{{ __(statuses[publication.status].label) }}</span>
                        </td>
                        <td class="px-6 py-4 text-right text-sm whitespace-nowrap">
                            <Link v-if="can('publications.update')" :href="edit.url(publication.id)" class="btn-icon-edit" :title="__('Editar')">
                                <AdminIcon name="pencil" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Editar') }}</span>
                            </Link>
                            <button v-if="can('publications.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="deleteModal?.open(destroy.url(publication.id))">
                                <AdminIcon name="trash" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Eliminar') }}</span>
                            </button>
                        </td>
                    </tr>
                    <tr v-if="publications.length === 0">
                        <td colspan="5" class="px-6 py-8 text-center text-sm text-slate-500">{{ __('Aún no hay publicaciones.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar esta publicación?')" :text="__('Dejará de verse en financiero. Esta acción no se puede deshacer.')" />
    </AdminLayout>
</template>
