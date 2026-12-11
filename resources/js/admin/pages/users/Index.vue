<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { create, destroy, edit, resetPassword } from '@/actions/App/Http/Controllers/UserController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import CreateLink from '@/admin/components/CreateLink.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import ResetPasswordModal from '@/admin/components/ResetPasswordModal.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';

defineProps<{
    users: {
        id: number;
        name: string;
        username: string;
        email: string | null;
        role: string | null;
        isSuperAdmin: boolean;
        pendingPassword: boolean;
        isMe: boolean;
        /** Within the signed-in user's reach (UserController::canManage()). */
        manageable: boolean;
    }[];
}>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);
const resetModal = ref<InstanceType<typeof ResetPasswordModal> | null>(null);
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Usuarios')" />
        </template>

        <CreateLink v-if="can('users.create')" :href="create.url()" :label="__('Nuevo usuario')" />

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Nombre') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Rol') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Correo') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="user in users" :key="user.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="user.manageable && can('users.update') && openRow($event, edit.url(user.id))">
                        <td class="px-6 py-4 text-sm text-slate-900">
                            {{ user.name }}
                            <span class="ml-1 text-slate-400">{{ '@' + user.username }}</span>
                            <span v-if="user.pendingPassword" class="ml-2 inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700" :title="__('Aún no ha cambiado su clave temporal')">
                                <AdminIcon name="key" class="h-3 w-3" />
                                {{ __('Clave temporal') }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-sm">
                            <span v-if="user.role" :class="['inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold', user.isSuperAdmin ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200']">
                                <AdminIcon v-if="user.isSuperAdmin" name="shield-check" class="h-3.5 w-3.5" />
                                {{ user.role }}
                            </span>
                            <span v-else class="text-slate-400">{{ __('Sin rol') }}</span>
                        </td>
                        <td class="px-6 py-4 text-sm text-slate-500">{{ user.email ?? '—' }}</td>
                        <td class="px-6 py-4 text-right text-sm whitespace-nowrap">
                            <button v-if="user.manageable && can('users.password')" type="button" class="btn-icon" :title="__('Generar clave temporal')" @click="resetModal?.open(user, resetPassword.url(user.id))">
                                <AdminIcon name="key" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Generar clave temporal') }}</span>
                            </button>
                            <Link v-if="user.manageable && can('users.update')" :href="edit.url(user.id)" class="btn-icon-edit" :title="__('Editar')">
                                <AdminIcon name="pencil" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Editar') }}</span>
                            </Link>
                            <button v-if="!user.isMe && user.manageable && can('users.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click="deleteModal?.open(destroy.url(user.id))">
                                <AdminIcon name="trash" class="h-4 w-4" />
                                <span class="sr-only">{{ __('Eliminar') }}</span>
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este usuario?')" />
        <ResetPasswordModal ref="resetModal" />
    </AdminLayout>
</template>
