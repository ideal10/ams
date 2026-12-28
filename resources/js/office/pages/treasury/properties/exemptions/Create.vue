<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { UiAlert, UiFileInput } from '@ideal10/stylebook';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import OutstandingYearsSelector from '@/office/components/property/OutstandingYearsSelector.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ExemptionController';
import type { Property } from '@/office/types/treasury/Property';
import type { OutstandingYear } from '@/office/types/treasury/OutstandingYear';
import type { PropertyTaxExemptionKind } from '@/office/types/treasury/PropertyTaxExemption';
import propertyExemptionsRoutes from '@/routes/office/treasury/properties/exemptions';

const page = usePage<{ errors: Record<string, string> }>();

const { property, kinds } = defineProps<{
    property: Property;
    kinds: Array<{ value: PropertyTaxExemptionKind; label: string }>;
    outstandingYears: OutstandingYear[];
    calculationError: string | null;
}>();


const form = useForm({
    kind: kinds[0]?.value ?? 'exoneration',
    years: [] as number[],
    document: null as File | null,
});
</script>

<template>
    <FormPage create-route="office.treasury.properties.exemptions.create" :create-href="propertyExemptionsRoutes.create(property.id!).url" :back-href="propertyExemptionsRoutes.index(property.id!).url"
        :layout="PropertyTax"
        title="Registrar Exoneración o Exento"
        :form="form"
        :submit-disabled="form.years.length === 0"
        @submit="form.post(store(property).url)"
    >
        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <UiAlert tone="info">
            <strong>Exoneración o exento de impuesto predial para el predio {{ property.cadastral_code }}</strong>
            <p class="text-note">
                Seleccione las vigencias. El monto se calcula con la liquidación vigente de cada año.
            </p>
        </UiAlert>

        <ErrorAlert v-if="calculationError" :message="calculationError" :dismissible="false"></ErrorAlert>
        <ErrorAlert v-if="form.errors.years" :key="form.errors.years" :message="form.errors.years"></ErrorAlert>

        <FormSection>
            <FormField id="kind" label="Tipo" :error="form.errors.kind" required>
                <SelectInput id="kind" v-model="form.kind" :options="kinds" :error="form.errors.kind"></SelectInput>
            </FormField>

            <UiFileInput
                v-model="form.document"
                class="ui-span-2"
                label="Documento soporte"
                :error="form.errors.document"
                hint="Resolución, acuerdo o acto administrativo que lo autoriza (PDF o imagen, máx. 10 MB)."
                required
                accept=".pdf,.jpg,.jpeg,.png"
                :max-size="10 * 1024 * 1024"
            ></UiFileInput>
        </FormSection>

        <UiAlert v-if="outstandingYears.length === 0 && !calculationError" tone="info">
            El predio no tiene vigencias con deuda pendiente.
        </UiAlert>

        <OutstandingYearsSelector v-else v-model="form.years" :years="outstandingYears"></OutstandingYearsSelector>
    </FormPage>
</template>
