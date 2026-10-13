<script setup lang="ts">
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import { usePermissions } from '@/private/composables/usePermissions';
import { update } from '@/actions/App/Private/Http/Controllers/Authorization/StaffUserController';
import type { StaffUserRow, RoleOption } from '@/private/types/Authorization';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

const props = defineProps<{ users: LengthAwarePaginator<StaffUserRow>, roles: RoleOption[] }>();

const { can } = usePermissions();

const selection = reactive<Record<string, string[]>>(
    Object.fromEntries(props.users.data.map(user => [user.id, [...user.roles]])),
);

function save(user: StaffUserRow) {
    router.put(update(user.id), { roles: selection[user.id] }, { preserveScroll: true });
}
</script>

<template>
    <Layout title="Usuarios">
        <ResourceTable
            :paginator="users"
            empty-title="No hay usuarios registrados."
            empty-message="Los usuarios se crean desde el inicio de sesión del personal."
        >
            <template #headers>
                <th>Usuario</th>
                <th>Nombre</th>
                <th>Correo</th>
                <th>Roles</th>
                <th v-if="can('authorization.users.assign_roles')">Acciones</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="user in items" :key="user.id">
                    <td>{{ user.username }}</td>
                    <td>{{ user.name }}</td>
                    <td>{{ user.email }}</td>
                    <td>
                        <div class="d-flex flex-wrap gap-3">
                            <div v-for="role in roles" :key="role.name" class="form-check">
                                <input
                                    :id="`${user.id}-${role.name}`"
                                    v-model="selection[user.id]"
                                    class="form-check-input"
                                    type="checkbox"
                                    :value="role.name"
                                    :disabled="!can('authorization.users.assign_roles')"
                                >
                                <label class="form-check-label" :for="`${user.id}-${role.name}`">{{ role.label }}</label>
                            </div>
                        </div>
                    </td>
                    <td v-if="can('authorization.users.assign_roles')" class="text-center">
                        <button class="btn btn-sm btn-outline-secondary" @click="save(user)">Guardar</button>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
