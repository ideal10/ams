<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import PermissionMatrix from '@/office/components/authorization/PermissionMatrix.vue';
import { update } from '@/actions/App/Office/Http/Controllers/Authorization/RoleController';
import type { PermissionModuleGroup, RoleDetail } from '@/office/types/Authorization';
import rolesRoutes from '@/routes/office/authorization/roles';

const props = defineProps<{ role: RoleDetail, permissionGroups: PermissionModuleGroup[] }>();

const form = useForm({
    name: props.role.name,
    permissions: [...props.role.permissions] as string[],
});
</script>

<template>
    <FormPage create-route="office.authorization.roles.create" :create-href="rolesRoutes.create().url" :back-href="rolesRoutes.index().url" title="Editar Rol" :form="form" @submit="form.put(update(role.id).url)">
        <FormSection>
            <FormField id="name" label="Nombre" :error="form.errors.name" required>
                <TextInput id="name" v-model="form.name" :disabled="role.is_built_in"></TextInput>
            </FormField>
        </FormSection>

        <FormSection>
            <PermissionMatrix v-model="form.permissions" :groups="permissionGroups"></PermissionMatrix>
        </FormSection>
    </FormPage>
</template>
