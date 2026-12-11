<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import NumberInput from '@/office/components/forms/inputs/NumberInput.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController';
import type { PropertyType } from '@/office/types/treasury/settings/PropertyType';
import persuasiveInvoiceGenerationsRoutes from '@/routes/office/treasury/persuasive_invoice_generations';

const { property_types } = defineProps<{
    property_types: PropertyType[];
}>();

const form = useForm({
    name: '',
    from_consecutive: null as number | null,
    from_year: null as number | null,
    to_year: null as number | null,
    minimum_debt: null as number | null,
    maximum_debt: null as number | null,
    property_type_ids: [] as number[],
});

function togglePropertyType(id: number) {
    const idx = form.property_type_ids.indexOf(id);
    if (idx >= 0) {
        form.property_type_ids.splice(idx, 1);
    } else {
        form.property_type_ids.push(id);
    }
}
</script>

<template>
    <FormPage create-route="office.treasury.persuasive_invoice_generations.create" :create-href="persuasiveInvoiceGenerationsRoutes.create().url" :back-href="persuasiveInvoiceGenerationsRoutes.index().url" :layout="PropertyTax" title="Nueva Generación de Facturas Persuasivas" :form="form" @submit="form.post(store().url)">
        <FormSection>
            <FormField id="name" label="Nombre (opcional)" :error="form.errors.name" :span="2">
                <TextInput id="name" v-model="form.name" placeholder="Ej: Facturas 2025"></TextInput>
            </FormField>
            <FormField id="from_consecutive" label="Consecutivo inicial (opcional)" :error="form.errors.from_consecutive">
                <NumberInput id="from_consecutive" v-model="form.from_consecutive" :min="1" placeholder="1"></NumberInput>
            </FormField>
            <FormField id="from_year" label="Vigencia desde" :error="form.errors.from_year">
                <NumberInput id="from_year" v-model="form.from_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="to_year" label="Vigencia hasta" :error="form.errors.to_year">
                <NumberInput id="to_year" v-model="form.to_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="minimum_debt" label="Deuda mínima" :error="form.errors.minimum_debt">
                <NumberInput id="minimum_debt" v-model="form.minimum_debt" :min="0"></NumberInput>
            </FormField>
            <FormField id="maximum_debt" label="Deuda máxima" :error="form.errors.maximum_debt">
                <NumberInput id="maximum_debt" v-model="form.maximum_debt" :min="0"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection>
            <FormField id="property_type_ids" label="Tipos de predio (dejar vacío para todos)" :error="form.errors.property_type_ids" :span="3">
                <div class="d-flex flex-wrap gap-2">
                    <div v-for="pt in property_types" :key="pt.id" class="form-check form-check-inline m-0">
                        <input class="form-check-input" type="checkbox" :id="`pt-${pt.id}`"
                            :value="pt.id" :checked="form.property_type_ids.includes(pt.id as number)"
                            @change="togglePropertyType(pt.id as number)">
                        <label class="form-check-label" :for="`pt-${pt.id}`">{{ pt.code }}</label>
                    </div>
                </div>
            </FormField>
        </FormSection>
    </FormPage>
</template>
