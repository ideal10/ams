<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import IcaTax from '@/private/layouts/IcaTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/EconomicActivityController';

const form = useForm({
    code: null as string | null,
    name: null as string | null,
    rate: null as number | null,
    division_code: null as string | null,
    group_code: null as string | null,
    section_code: null as string | null,
    version: null as number | null,
});
</script>

<template>
    <FormPage :layout="IcaTax" title="Crear Actividad Económica" :form="form" @submit="form.post(store())">
        <FormSection>
            <FormField id="code" label="Código CIIU" :error="form.errors.code" required>
                <TextInput id="code" v-model="form.code"></TextInput>
            </FormField>
            <FormField id="name" label="Nombre" :error="form.errors.name" required>
                <TextInput id="name" v-model="form.name"></TextInput>
            </FormField>
            <FormField id="rate" label="Tarifa (por mil)" :error="form.errors.rate" required>
                <NumberInput id="rate" v-model="form.rate" :min="0" :step="0.001"></NumberInput>
            </FormField>
            <FormField id="version" label="Versión CIIU" :error="form.errors.version" required>
                <NumberInput id="version" v-model="form.version" :min="1"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection title="Jerarquía CIIU (opcional)">
            <FormField id="division-code" label="División" :error="form.errors.division_code">
                <TextInput id="division-code" v-model="form.division_code"></TextInput>
            </FormField>
            <FormField id="group-code" label="Grupo" :error="form.errors.group_code">
                <TextInput id="group-code" v-model="form.group_code"></TextInput>
            </FormField>
            <FormField id="section-code" label="Sección" :error="form.errors.section_code">
                <TextInput id="section-code" v-model="form.section_code"></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
