<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import { update } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTypeController';
import type { PropertyType } from '@/private/types/treasury/settings/PropertyType';

const props = defineProps<{ propertyType: PropertyType }>();

const form = useForm({
    name: props.propertyType.name,
    code: props.propertyType.code,
});
</script>

<template>
    <FormPage :layout="PropertyTax" title="Editar Tipo de Predio" :form="form" @submit="form.put(update(propertyType))">
        <FormSection>
            <FormField id="name" label="Nombre" :error="form.errors.name" required>
                <TextInput id="name" v-model="form.name"></TextInput>
            </FormField>
            <FormField id="code" label="Código" :error="form.errors.code" required>
                <TextInput id="code" v-model="form.code"></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
