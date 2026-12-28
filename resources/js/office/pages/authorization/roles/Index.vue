<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { UiBadge } from '@ideal10/stylebook';
import Layout from '@/office/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import RowActions from '@/office/components/tables/RowActions.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { create, edit, destroy } from '@/actions/App/Office/Http/Controllers/Authorization/RoleController';
import type { RoleSummary } from '@/office/types/Authorization';

defineProps<{ roles: RoleSummary[] }>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Roles">
        <template #actions>
            <ActionButtons :enable-create="can('authorization.roles.manage')" @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceTable
            :items="roles"
            empty-title="No hay roles registrados."
            empty-message="Crea un rol para agrupar los permisos del personal."
        >
            <template #headers>
                <th>Rol</th>
                <th>Usuarios</th>
                <th>Permisos</th>
                <th v-if="can('authorization.roles.manage')">Acciones</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="role in items" :key="role.id">
                    <td>
                        {{ role.label }}
                        <UiBadge v-if="role.is_protected" class="ml-1" tone="primary" label="Acceso total"></UiBadge>
                        <UiBadge v-else-if="role.is_built_in" class="ml-1" label="Predeterminado"></UiBadge>
                    </td>
                    <td class="text-center">{{ role.users_count }}</td>
                    <td class="text-center">{{ role.is_protected ? 'Todos' : role.permissions_count }}</td>
                    <RowActions
                        v-if="can('authorization.roles.manage')"
                        :show-edit="!role.is_protected"
                        :show-delete="!role.is_protected && !role.is_built_in"
                        @edit="router.get(edit(role.id))"
                        @delete="router.delete(destroy(role.id))"
                    ></RowActions>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
