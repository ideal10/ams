<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import PermissionMatrix from '@/office/components/authorization/PermissionMatrix.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Authorization/RoleController';
import type { PermissionModuleGroup } from '@/office/types/Authorization';
import rolesRoutes from '@/routes/office/authorization/roles';

defineProps<{ permissionGroups: PermissionModuleGroup[] }>();

const form = useForm({
    name: null as string | null,
    permissions: [] as string[],
});
</script>

<template>
    <FormPage create-route="office.authorization.roles.create" :create-href="rolesRoutes.create().url" :back-href="rolesRoutes.index().url" title="Crear Rol" :form="form" @submit="form.post(store().url)">
        <FormSection>
            <FormField id="name" label="Nombre" :error="form.errors.name" required>
                <TextInput id="name" v-model="form.name"></TextInput>
            </FormField>
        </FormSection>

        <FormSection>
            <PermissionMatrix v-model="form.permissions" :groups="permissionGroups"></PermissionMatrix>
        </FormSection>
    </FormPage>
</template>
