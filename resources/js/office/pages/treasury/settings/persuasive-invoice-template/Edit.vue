<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import { update } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceTemplateSettingController';

type TemplateOption = { value: string; label: string };

const props = defineProps<{
    template: string | null;
    options: TemplateOption[];
}>();

const form = useForm({
    persuasive_invoice_template: props.template,
});
</script>

<template>
    <FormPage :layout="PropertyTax" title="Plantilla de factura persuasiva" :form="form" @submit="form.patch(update().url)">
        <FormSection>
            <FormField
                id="persuasive_invoice_template"
                label="Plantilla PDF"
                :error="form.errors.persuasive_invoice_template"
            >
                <SelectInput
                    id="persuasive_invoice_template"
                    v-model="form.persuasive_invoice_template"
                    :options="options"
                    placeholder="— Plantilla clásica (por defecto) —"
                ></SelectInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
