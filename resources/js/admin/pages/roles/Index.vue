<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { create, destroy, edit } from '@/actions/App/Http/Controllers/RoleController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import CreateLink from '@/admin/components/CreateLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';

// Super admin first.
defineProps<{
    roles: {
        id: number;
        name: string;
        usersCount: number;
        /** AdminPermissions::describe(), or null without permissions (and for the Super admin). */
        summary: string | null;
        isSuperAdmin: boolean;
        editable: boolean;
        isMine: boolean;
    }[];
}>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Roles')" />
        </template>

        <CreateLink v-if="can('roles.create')" :href="create.url()" :label="__('Nuevo rol')" />

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Rol') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Permisos') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Usuarios') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="role in roles" :key="role.id" :class="role.editable && can('roles.update') ? 'cursor-pointer hover:bg-emerald-50/40' : ''" @dblclick="role.editable && can('roles.update') && openRow($event, edit.url(role.id))">
                        <td class="px-6 py-4 text-sm font-semibold whitespace-nowrap text-slate-900">
                            <span v-if="role.isSuperAdmin" class="inline-flex items-center gap-1.5">
                                <AdminIcon name="shield-check" class="h-4 w-4 text-emerald-600" />
                                {{ role.name }}
                            </span>
                            <template v-else>{{ role.name }}</template>
                            <span v-if="role.isMine" class="ml-2 rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-500">{{ __('Tu rol') }}</span>
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-500">
                            <span v-if="role.isSuperAdmin" class="font-medium text-emerald-700">{{ __('Acceso total, incluidos usuarios y roles') }}</span>
                            <template v-else>{{ role.summary ?? __('Ningún permiso') }}</template>
                        </td>
                        <td class="px-6 py-4 text-sm whitespace-nowrap text-slate-500">{{ role.usersCount === 1 ? __('1 usuario') : __(':count usuarios', { count: role.usersCount }) }}</td>
                        <td class="px-6 py-4 text-right text-sm whitespace-nowrap">
                            <template v-if="role.editable">
                                <Link v-if="can('roles.update')" :href="edit.url(role.id)" class="btn-icon-edit" :title="__('Editar')">
                                    <AdminIcon name="pencil" class="h-4 w-4" />
                                    <span class="sr-only">{{ __('Editar') }}</span>
                                </Link>
                                <button v-if="can('roles.delete')" type="button" class="btn-icon-delete disabled:cursor-not-allowed disabled:opacity-40" :disabled="role.usersCount > 0"
                                        :title="role.usersCount > 0 ? __('Tiene usuarios asignados: cámbiales el rol antes de eliminarlo.') : __('Eliminar')"
                                        @click="deleteModal?.open(destroy.url(role.id))">
                                    <AdminIcon name="trash" class="h-4 w-4" />
                                    <span class="sr-only">{{ __('Eliminar') }}</span>
                                </button>
                            </template>
                            <span v-else-if="!role.isSuperAdmin && !role.isMine" class="inline-flex items-center gap-1 text-xs text-slate-400" :title="__('Tiene permisos que tú no tienes.')">
                                <AdminIcon name="shield-check" class="h-4 w-4" />
                                {{ __('Fuera de tu alcance') }}
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este rol?')" />
    </AdminLayout>
</template>
