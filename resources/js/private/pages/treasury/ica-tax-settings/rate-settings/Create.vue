<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import IcaTax from '@/private/layouts/IcaTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import SelectInput from '@/private/components/forms/inputs/SelectInput.vue';
import TextInput from '@/private/components/forms/inputs/TextInput.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/RateSettingController';

const rateTypeOptions = [
    { value: 'commercial', label: 'Actividades Comerciales' },
    { value: 'industrial', label: 'Actividades Industriales' },
    { value: 'services', label: 'Actividades de Servicios' },
];

const form = useForm({
    type: null as string | null,
    value: null as number | null,
    applies_from_year: null as number | null,
    applies_to_year: null as number | null,
    legacy_concept_code: null as string | null,
});
</script>

<template>
    <FormPage :layout="IcaTax" title="Crear Tarifa ICA" :form="form" @submit="form.post(store())">
        <FormSection>
            <FormField id="type" label="Tipo" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="rateTypeOptions"></SelectInput>
            </FormField>
            <FormField id="value" label="Tarifa (por mil)" :error="form.errors.value" required>
                <NumberInput id="value" v-model="form.value" :min="0" :step="0.01"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection title="Vigencia">
            <FormField id="applies-from-year" label="Año inicial" :error="form.errors.applies_from_year" required>
                <NumberInput id="applies-from-year" v-model="form.applies_from_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-to-year" label="Año final" :error="form.errors.applies_to_year">
                <NumberInput id="applies-to-year" v-model="form.applies_to_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection title="Referencia legada (opcional)">
            <FormField id="legacy-concept-code" label="Código de concepto (financiero)" :error="form.errors.legacy_concept_code">
                <TextInput id="legacy-concept-code" v-model="form.legacy_concept_code"></TextInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
