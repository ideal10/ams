<script setup lang="ts">
/**
 * Entidades → Niveles de entidad: the levels of the entity hierarchy
 * (department, municipality, dependency…), edited inline on one page. An
 * entity on a deleted level keeps existing without a level.
 */
import { useForm, type InertiaForm } from '@inertiajs/vue3';
import { reactive, ref, watch } from 'vue';
import { destroy, store, update } from '@/actions/App/Http/Controllers/EntityLevelController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import InputError from '@/admin/components/form/InputError.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { useTrans } from '@/admin/lib/i18n';

interface Level {
    id: number;
    name: string;
    sort_order: number;
    entities_count: number;
}

const props = defineProps<{ levels: Level[] }>();

const __ = useTrans();
const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);
const newLevel = useForm({ name: '', sort_order: 0 });

type LevelForm = InertiaForm<{ name: string; sort_order: number }>;

// Rebuilt whenever the server sends the levels again (after add, save or delete).
const editForms = reactive<Record<number, LevelForm>>({});
watch(() => props.levels, (levels) => {
    for (const key of Object.keys(editForms)) {
        delete editForms[Number(key)];
    }

    for (const level of levels) {
        editForms[level.id] = useForm({ name: level.name, sort_order: level.sort_order });
    }
}, { immediate: true });

function add(): void {
    newLevel.post(store.url(), { onSuccess: () => newLevel.reset(), preserveScroll: true });
}

function save(level: Level): void {
    editForms[level.id]?.put(update.url(level.id), { preserveScroll: true });
}

function confirmDelete(level: Level): void {
    deleteModal.value?.open(
        destroy.url(level.id),
        level.entities_count ? __(':count entidad(es) quedarán sin nivel.', { count: level.entities_count }) : null,
    );
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Niveles de entidad')" />
        </template>

        <p class="mb-4 max-w-3xl text-sm text-slate-500">{{ __('Clasifican las entidades del directorio (departamento, municipio, dependencia…). El orden decide cómo se listan.') }}</p>

        <form v-if="can('entity-levels.create')" class="card mb-6" @submit.prevent="add">
            <h2 class="mb-4 font-bold text-slate-900">{{ __('Nuevo nivel') }}</h2>
            <div class="grid items-start gap-3 sm:grid-cols-[minmax(0,1fr)_8rem_auto]">
                <div>
                    <label for="new-level-name" class="field-label">{{ __('Nombre') }}</label>
                    <input id="new-level-name" v-model="newLevel.name" type="text" class="field-input" :placeholder="__('Municipio')" required>
                    <InputError :message="newLevel.errors.name" class="mt-2" />
                </div>
                <div>
                    <label for="new-level-order" class="field-label">{{ __('Orden') }}</label>
                    <input id="new-level-order" v-model.number="newLevel.sort_order" type="number" min="0" class="field-input">
                    <InputError :message="newLevel.errors.sort_order" class="mt-2" />
                </div>
                <div class="sm:pt-7">
                    <button type="submit" class="btn-primary w-full !px-4 !py-2.5" :disabled="newLevel.processing">
                        <AdminIcon name="plus" class="h-4 w-4" />
                        {{ __('Agregar') }}
                    </button>
                </div>
            </div>
        </form>

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Nombre') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Orden') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Entidades') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="level in levels" :key="level.id" class="hover:bg-emerald-50/40">
                        <td class="px-6 py-3">
                            <input v-if="editForms[level.id]" v-model="editForms[level.id]!.name" type="text" class="field-input !py-2" :aria-label="__('Nombre')" :disabled="!can('entity-levels.update')" @keydown.enter.prevent="save(level)">
                            <InputError :message="editForms[level.id]?.errors.name" class="mt-1" />
                        </td>
                        <td class="w-32 px-6 py-3">
                            <input v-if="editForms[level.id]" v-model.number="editForms[level.id]!.sort_order" type="number" min="0" class="field-input !py-2" :aria-label="__('Orden')" :disabled="!can('entity-levels.update')" @keydown.enter.prevent="save(level)">
                            <InputError :message="editForms[level.id]?.errors.sort_order" class="mt-1" />
                        </td>
                        <td class="px-6 py-3 text-sm text-slate-500">{{ level.entities_count }}</td>
                        <td class="px-6 py-3 text-right text-sm whitespace-nowrap">
                            <button v-if="can('entity-levels.update')" type="button" class="btn-icon-edit" :title="__('Guardar')" :disabled="editForms[level.id]?.processing" @click="save(level)">
                                <AdminIcon name="check" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Guardar') }}</span>
                            </button>
                            <button v-if="can('entity-levels.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="confirmDelete(level)">
                                <AdminIcon name="trash" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Eliminar') }}</span>
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!levels.length">
                        <td colspan="4" class="px-6 py-10 text-center text-sm text-slate-500">{{ __('Todavía no hay niveles.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este nivel?')" :text="__('Las entidades de este nivel se conservan, sin nivel.')" />
    </AdminLayout>
</template>
