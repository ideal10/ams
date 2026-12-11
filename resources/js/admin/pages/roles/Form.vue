<script setup lang="ts">
/**
 * A role: its name and the permissions matrix (rows = sections, columns =
 * actions; App\AdminPermissions). Ticking create/edit/delete also ticks
 * "view" (the section must be reachable to use them); unticking "view"
 * clears the row. Cells the signed-in user cannot grant are locked.
 */
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { index, store, update } from '@/actions/App/Http/Controllers/RoleController';
import BackLink from '@/admin/components/BackLink.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import InputError from '@/admin/components/form/InputError.vue';
import InputLabel from '@/admin/components/form/InputLabel.vue';
import PrimaryButton from '@/admin/components/form/PrimaryButton.vue';
import TextInput from '@/admin/components/form/TextInput.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';

interface Section {
    key: string;
    label: string;
    group: string;
    actions: string[];
}

const props = defineProps<{
    role: { id: number; name: string; permissions: string[] } | null;
    sections: Section[];
    /** Column headings: { view: 'Ver', create: 'Crear', … }. */
    actions: Record<string, string>;
    /** Permissions this user may give (their own; all for the Super admin). */
    grantable: string[];
}>();

const form = useForm({
    name: props.role?.name ?? '',
    permissions: [...(props.role?.permissions ?? [])],
});

// Sections under their sidebar group headings.
const groups = computed(() => props.sections.reduce<{ label: string; sections: Section[] }[]>((list, section) => {
    const last = list[list.length - 1];

    if (last?.label === section.group) {
        last.sections.push(section);
    } else {
        list.push({ label: section.group, sections: [section] });
    }

    return list;
}, []));

const has = (name: string): boolean => form.permissions.includes(name);
const canGrant = (name: string): boolean => props.grantable.includes(name);

function add(name: string): void {
    if (!has(name)) {
        form.permissions.push(name);
    }
}

function remove(name: string): void {
    form.permissions = form.permissions.filter((permission) => permission !== name);
}

function toggle(section: Section, action: string): void {
    const name = `${section.key}.${action}`;

    if (has(name)) {
        // Without "view" nothing else in the row is usable.
        if (action === 'view') {
            section.actions.forEach((a) => remove(`${section.key}.${a}`));
        } else {
            remove(name);
        }

        return;
    }

    add(name);

    if (action !== 'view') {
        add(`${section.key}.view`);
    }
}

const rowActions = (section: Section): string[] => section.actions.filter((a) => canGrant(`${section.key}.${a}`));
const rowFull = (section: Section): boolean => rowActions(section).length > 0 && rowActions(section).every((a) => has(`${section.key}.${a}`));

function toggleRow(section: Section): void {
    const full = rowFull(section);
    rowActions(section).forEach((a) => (full ? remove : add)(`${section.key}.${a}`));
}

function submit(): void {
    if (props.role) {
        form.put(update.url(props.role.id));
    } else {
        form.post(store.url());
    }
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="role ? __('Editar rol') : __('Nuevo rol')" />
        </template>

        <div class="mx-auto max-w-4xl">
            <BackLink :href="index.url()" />

            <form method="POST" class="space-y-6" @submit.prevent="submit">
                <div class="card">
                    <InputLabel for="name" :value="__('Nombre del rol')" />
                    <TextInput id="name" v-model="form.name" name="name" type="text" class="mt-1 block w-full" :placeholder="__('Ej.: Editor de contenido')" required autofocus />
                    <InputError :message="form.errors.name" class="mt-2" />
                </div>

                <div class="card relative overflow-x-auto p-0">
                    <div class="px-6 pt-6 pb-4">
                        <h2 class="text-base font-bold text-slate-900">{{ __('Permisos') }}</h2>
                        <p class="mt-1 text-sm text-slate-500">{{ __('Marca lo que este rol puede hacer en cada sección. Solo puedes dar permisos que tú también tienes.') }}</p>
                    </div>

                    <table class="min-w-full">
                        <thead class="bg-emerald-50/60">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Sección') }}</th>
                                <th v-for="(label, action) in actions" :key="action" class="px-3 py-3 text-center text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ label }}</th>
                                <th class="px-6 py-3 text-center text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Todo') }}</th>
                            </tr>
                        </thead>
                        <tbody v-for="group in groups" :key="group.label">
                            <tr>
                                <td :colspan="Object.keys(actions).length + 2" class="admin-sidebar-group-label border-t border-slate-100 px-6 pt-4 pb-1">{{ group.label }}</td>
                            </tr>
                            <tr v-for="section in group.sections" :key="section.key" class="hover:bg-emerald-50/40">
                                <td class="px-6 py-3 text-sm font-medium text-slate-900">{{ section.label }}</td>
                                <td v-for="(label, action) in actions" :key="action" class="px-3 py-3 text-center">
                                    <input v-if="section.actions.includes(action)" type="checkbox"
                                           class="h-5 w-5 cursor-pointer rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 disabled:cursor-not-allowed disabled:opacity-30"
                                           :checked="has(`${section.key}.${action}`)"
                                           :disabled="!canGrant(`${section.key}.${action}`)"
                                           :title="canGrant(`${section.key}.${action}`) ? undefined : __('No puedes dar un permiso que tú no tienes.')"
                                           :aria-label="`${section.label}: ${label}`"
                                           @change="toggle(section, action)">
                                    <span v-else class="text-slate-300" aria-hidden="true">—</span>
                                </td>
                                <td class="px-6 py-3 text-center">
                                    <button v-if="rowActions(section).length" type="button" :class="['rounded-lg px-2.5 py-1 text-xs font-semibold transition', rowFull(section) ? 'bg-emerald-600 text-white hover:bg-emerald-500' : 'bg-slate-100 text-slate-500 hover:bg-emerald-50 hover:text-emerald-700']" @click="toggleRow(section)">
                                        {{ rowFull(section) ? __('Quitar') : __('Todo') }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <InputError :message="form.errors.permissions" class="px-6 pb-4" />
                </div>

                <div class="flex justify-end">
                    <PrimaryButton :disabled="form.processing">{{ role ? __('Actualizar') : __('Guardar') }}</PrimaryButton>
                </div>
            </form>
        </div>
    </AdminLayout>
</template>
