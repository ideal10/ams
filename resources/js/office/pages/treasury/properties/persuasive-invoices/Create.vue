<script setup lang="ts">
import { computed } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import { UiAlert, UiCheckbox, UiPanel, UiStat, UiTable, type UiColumn } from '@ideal10/stylebook';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import DateInput from '@/office/components/forms/inputs/DateInput.vue';
import { formatCurrency } from '@/office/formatting';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceController';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';
import propertyPersuasiveInvoicesRoutes from '@/routes/office/treasury/properties/persuasive_invoices';

const page = usePage<{ errors: Record<string, string> }>();

const { property, assessments, invoiced_years } = defineProps<{
    property: Property;
    assessments: PropertyTaxAssessment[];
    /** Fiscal years already carried by an active persuasive invoice, mapped to that invoice's consecutive. */
    invoiced_years: Record<number, number>;
}>();

function invoicedIn(year: number): number | undefined {
    return invoiced_years[year];
}


const form = useForm({
    years: assessments.map((a) => a.fiscal_year).filter((year) => invoicedIn(year) === undefined),
    notice_date: new Date().toISOString().substring(0, 10),
});

const total = computed(() =>
    assessments.filter((a) => form.years.includes(a.fiscal_year)).reduce((sum, a) => sum + Number(a.total), 0),
);

function toggleYear(year: number) {
    if (invoicedIn(year) !== undefined) {
        return;
    }

    const index = form.years.indexOf(year);

    if (index === -1) {
        form.years.push(year);
    } else {
        form.years.splice(index, 1);
    }
}

const columns: UiColumn[] = [
    { key: 'include', label: '', fit: true },
    { key: 'fiscal_year', label: 'Vigencia' },
    { key: 'total', label: 'Total', align: 'right', format: (value: number | string) => formatCurrency(Number(value)) },
];

const selectedCount = computed(() => form.years.length);

function formatSelectedTotal(value: number): string {
    return selectedCount.value === 0 ? '—' : formatCurrency(value);
}
</script>

<template>
    <FormPage create-route="office.treasury.properties.persuasive_invoices.create" :create-href="propertyPersuasiveInvoicesRoutes.create(property.id!).url" :back-href="propertyPersuasiveInvoicesRoutes.index(property.id!).url"
        :layout="PropertyTax"
        title="Generar Factura Persuasiva"
        :form="form"
        @submit="form.post(store(property).url)"
    >
        <ErrorAlert v-if="page.props.errors?.error" :message="page.props.errors.error"></ErrorAlert>

        <UiAlert tone="info">
            <strong>Generar factura persuasiva para el predio {{ property.cadastral_code }}</strong>
        </UiAlert>

        <FormSection>
            <FormField id="notice_date" label="Fecha de la factura" :error="form.errors.notice_date">
                <DateInput id="notice_date" v-model="form.notice_date"></DateInput>
            </FormField>
        </FormSection>

        <div class="grid grid-cols-2 gap-gap md:grid-cols-4">
            <UiStat label="Vigencias seleccionadas" :value="selectedCount || '—'"></UiStat>
            <UiStat label="Total a incluir" :value="formatSelectedTotal(total)"></UiStat>
        </div>

        <UiPanel title="Vigencias a incluir" flush>
            <UiTable :columns="columns" :rows="assessments" row-key="fiscal_year">
                <template #cell-include="{ row }">
                    <UiCheckbox
                        :model-value="form.years.includes(row.fiscal_year)"
                        :disabled="invoicedIn(row.fiscal_year) !== undefined"
                        @update:model-value="toggleYear(row.fiscal_year)"
                    ></UiCheckbox>
                </template>
                <template #cell-fiscal_year="{ row }">
                    {{ row.fiscal_year }}
                    <span v-if="invoicedIn(row.fiscal_year) !== undefined" class="ml-2 text-note text-muted">
                        Incluida en la factura No. {{ invoicedIn(row.fiscal_year) }}
                    </span>
                </template>
            </UiTable>
        </UiPanel>
        <UiAlert v-if="form.errors.years" tone="danger">{{ form.errors.years }}</UiAlert>
    </FormPage>
</template>
