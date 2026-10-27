<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import ErrorAlert from '@/private/components/state/ErrorAlert.vue';
import OutstandingYearsSelector from '@/private/components/property/OutstandingYearsSelector.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ExemptionController';
import type { Property } from '@/private/types/treasury/Property';
import type { OutstandingYear } from '@/private/types/treasury/OutstandingYear';
import type { PropertyTaxExemptionKind } from '@/private/types/treasury/PropertyTaxExemption';

const { property, kinds } = defineProps<{
    property: Property;
    kinds: Array<{ value: PropertyTaxExemptionKind; label: string }>;
    outstandingYears: OutstandingYear[];
    calculationError: string | null;
}>();

const page = usePage<{ errors: Record<string, string> }>();

const form = useForm({
    kind: kinds[0]?.value ?? 'exoneration',
    years: [] as number[],
    document: null as File | null,
});
</script>

<template>
    <FormPage
        :layout="PropertyTax"
        title="Registrar Exoneración o Exento"
        :form="form"
        :submit-disabled="form.years.length === 0"
        @submit="form.post(store(property).url)"
    >
        <div class="alert alert-info">
            <strong>Exoneración o exento de impuesto predial para el predio {{ property.cadastral_code }}</strong>
            <p class="mb-0 small">
                Seleccione las vigencias. El monto se calcula con la liquidación vigente de cada año.
            </p>
        </div>

        <ErrorAlert v-if="calculationError" :message="calculationError" :dismissible="false"></ErrorAlert>
        <ErrorAlert v-if="page.props.errors?.error" :key="page.props.errors.error" :message="page.props.errors.error"></ErrorAlert>
        <ErrorAlert v-if="form.errors.years" :key="form.errors.years" :message="form.errors.years"></ErrorAlert>

        <FormSection>
            <FormField id="kind" label="Tipo" :error="form.errors.kind" required>
                <select id="kind" v-model="form.kind" class="form-select form-select-sm" :class="{ 'is-invalid': form.errors.kind }">
                    <option v-for="kind in kinds" :key="kind.value" :value="kind.value">{{ kind.label }}</option>
                </select>
            </FormField>

            <FormField
                id="document"
                label="Documento soporte"
                :error="form.errors.document"
                hint="Resolución, acuerdo o acto administrativo que lo autoriza (PDF o imagen, máx. 10 MB)."
                required
                :span="2"
            >
                <input
                    id="document"
                    type="file"
                    class="form-control form-control-sm"
                    :class="{ 'is-invalid': form.errors.document }"
                    accept=".pdf,.jpg,.jpeg,.png"
                    @input="form.document = ($event.target as HTMLInputElement).files?.[0] ?? null"
                >
            </FormField>
        </FormSection>

        <div v-if="outstandingYears.length === 0 && !calculationError" class="alert alert-secondary mt-3">
            El predio no tiene vigencias con deuda pendiente.
        </div>

        <OutstandingYearsSelector v-else v-model="form.years" :years="outstandingYears" class="mt-3"></OutstandingYearsSelector>
    </FormPage>
</template>
