<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import PermissionMatrix from '@/private/components/authorization/PermissionMatrix.vue';
import { update } from '@/actions/App/Private/Http/Controllers/Authorization/RoleController';
import type { PermissionModuleGroup, RoleDetail } from '@/private/types/Authorization';

const props = defineProps<{ role: RoleDetail, permissionGroups: PermissionModuleGroup[] }>();

const form = useForm({
    name: props.role.name,
    permissions: [...props.role.permissions] as string[],
});
</script>

<template>
    <FormPage title="Editar Rol" :form="form" @submit="form.put(update(role.id))">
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
