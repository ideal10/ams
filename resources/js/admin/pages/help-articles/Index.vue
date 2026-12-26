<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { create, destroy, edit, reorder, toggle as toggleRoute } from '@/actions/App/Http/Controllers/HelpArticleController';
import { edit as editModule, index as modulesIndex } from '@/actions/App/Http/Controllers/HelpModuleController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import BackLink from '@/admin/components/BackLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import ReorderArrows from '@/admin/components/ReorderArrows.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';

interface ArticleRow {
    id: number;
    slug: string;
    title: string;
    published: boolean;
}

// A help module's page (double click on the Ayuda list): its articles.
defineProps<{
    module: { id: number; name: string; financieroModule: string | null };
    articles: ArticleRow[];
}>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);

function toggle(article: ArticleRow): void {
    router.patch(toggleRoute.url(article.slug), {}, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="module.name" />
        </template>

        <BackLink :href="modulesIndex.url()" />

        <div class="mb-4 flex items-center justify-between gap-4">
            <p class="text-sm text-slate-500">
                {{ __('Módulo de financiero:') }}
                <span class="font-medium text-slate-700">{{ module.financieroModule ?? __('Ayuda general (todos los usuarios)') }}</span>.
                {{ __('Un artículo nuevo queda como borrador hasta que lo publiques.') }}
            </p>
            <div class="flex shrink-0 items-center gap-2">
                <Link v-if="can('help.update')" :href="editModule.url(module.id)" class="btn-secondary !px-4 !py-2 text-xs">{{ __('Editar módulo') }}</Link>
                <Link v-if="can('help.create')" :href="create.url({ query: { module: module.id } })" class="btn-primary !px-4 !py-2 text-xs">{{ __('Nuevo artículo') }}</Link>
            </div>
        </div>

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Orden') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Título') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Dirección en financiero') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Publicado') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="(article, i) in articles" :key="article.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="can('help.update') && openRow($event, edit.url(article.slug))">
                        <td class="px-6 py-4 text-sm text-slate-500">
                            <ReorderArrows v-if="can('help.update')" :action="reorder.url()" :ids="articles.map((a) => a.id)" :index="i" />
                        </td>
                        <td class="max-w-xs truncate px-6 py-4 text-sm text-slate-900">{{ article.title }}</td>
                        <td class="px-6 py-4 text-sm text-slate-500">/principal/ayuda/{{ article.slug }}</td>
                        <td class="px-6 py-4 text-sm">
                            <form method="POST" @submit.prevent="toggle(article)">
                                <button type="submit" :disabled="!can('help.update')" class="disabled:cursor-default" :class="[article.published ? 'text-emerald-700' : 'text-slate-400', 'font-semibold']">
                                    {{ article.published ? __('Sí') : __('Borrador') }}
                                </button>
                            </form>
                        </td>
                        <td class="px-6 py-4 text-right text-sm whitespace-nowrap">
                            <Link v-if="can('help.update')" :href="edit.url(article.slug)" class="btn-icon-edit" :title="__('Editar')">
                                <AdminIcon name="pencil" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Editar') }}</span>
                            </Link>
                            <button v-if="can('help.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="deleteModal?.open(destroy.url(article.slug))">
                                <AdminIcon name="trash" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Eliminar') }}</span>
                            </button>
                        </td>
                    </tr>
                    <tr v-if="articles.length === 0">
                        <td colspan="5" class="px-6 py-8 text-center text-sm text-slate-500">{{ __('Este módulo aún no tiene artículos.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este artículo?')" />
    </AdminLayout>
</template>
