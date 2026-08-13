<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import IcaTax from '@/private/layouts/IcaTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import { update } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/EconomicActivityController';
import type { ICATaxEconomicActivity } from '@/private/types/treasury/settings/ICATaxEconomicActivity';

const props = defineProps<{ economicActivity: ICATaxEconomicActivity }>();

const form = useForm({
    code: props.economicActivity.code,
    name: props.economicActivity.name,
    rate: props.economicActivity.rate,
    division_code: props.economicActivity.division_code,
    group_code: props.economicActivity.group_code,
    section_code: props.economicActivity.section_code,
    version: props.economicActivity.version,
});
</script>

<template>
    <FormPage :layout="IcaTax" title="Editar Actividad Económica" :form="form" @submit="form.put(update(economicActivity))">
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
