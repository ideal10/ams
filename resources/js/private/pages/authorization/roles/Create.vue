<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import PermissionMatrix from '@/private/components/authorization/PermissionMatrix.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Authorization/RoleController';
import type { PermissionModuleGroup } from '@/private/types/Authorization';

defineProps<{ permissionGroups: PermissionModuleGroup[] }>();

const form = useForm({
    name: null as string | null,
    permissions: [] as string[],
});
</script>

<template>
    <FormPage title="Crear Rol" :form="form" @submit="form.post(store())">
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
