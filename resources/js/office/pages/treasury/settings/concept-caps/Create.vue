<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import NumberInput from '@/office/components/forms/inputs/NumberInput.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptCapController';
import conceptCapsRoutes from '@/routes/office/treasury/property_tax_settings/concept_caps';

const props = defineProps<{
    typeLabels: Record<string, string>;
}>();

const typeOptions = Object.entries(props.typeLabels).map(([value, label]) => ({ value, label }));

const form = useForm({
    type: null as string | null,
    percentage: null as number | null,
    priority: 100,
});
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.concept_caps.create" :create-href="conceptCapsRoutes.create().url" :back-href="conceptCapsRoutes.index().url" :layout="PropertyTax" title="Crear Tope de Tarifa" :form="form" @submit="form.post(store())">
        <FormSection>
            <FormField id="type" label="Tipo de tope" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="typeOptions"></SelectInput>
            </FormField>
            <FormField id="percentage" label="Porcentaje (%)" :error="form.errors.percentage" required>
                <NumberInput id="percentage" v-model="form.percentage" :min="0" :step="0.01"></NumberInput>
            </FormField>
            <FormField id="priority" label="Prioridad" :error="form.errors.priority" required>
                <NumberInput id="priority" v-model="form.priority" :min="1"></NumberInput>
                <p class="small text-muted mt-1 mb-0">Número menor = mayor prioridad. Los topes se aplican de menor a mayor prioridad.</p>
            </FormField>
        </FormSection>
    </FormPage>
</template>
