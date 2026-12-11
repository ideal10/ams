<script setup lang="ts">
import { computed } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import DateInput from '@/office/components/forms/inputs/DateInput.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import { formatCurrency } from '@/office/formatting';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceController';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxAssessment } from '@/office/types/treasury/PropertyTaxAssessment';
import propertyPersuasiveInvoicesRoutes from '@/routes/office/treasury/properties/persuasive_invoices';

const { property, assessments, invoiced_years } = defineProps<{
    property: Property;
    assessments: PropertyTaxAssessment[];
    /** Fiscal years already carried by an active persuasive invoice, mapped to that invoice's consecutive. */
    invoiced_years: Record<number, number>;
}>();

function invoicedIn(year: number): number | undefined {
    return invoiced_years[year];
}

const page = usePage<{ errors: Record<string, string> }>();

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

        <div class="alert alert-info">
            <strong>Generar factura persuasiva para el predio {{ property.cadastral_code }}</strong>
        </div>

        <FormSection>
            <FormField id="notice_date" label="Fecha de la factura" :error="form.errors.notice_date">
                <DateInput id="notice_date" v-model="form.notice_date"></DateInput>
            </FormField>
        </FormSection>

        <div class="card mb-3">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Vigencias seleccionadas</div>
                        <div class="fw-medium fs-5">{{ selectedCount || '—' }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted small">Total a incluir</div>
                        <div class="fw-bold fs-5">{{ formatSelectedTotal(total) }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">Vigencias a incluir</div>
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th></th>
                        <th>Vigencia</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="a in assessments" :key="a.fiscal_year">
                        <td>
                            <input
                                type="checkbox"
                                class="form-check-input"
                                :checked="form.years.includes(a.fiscal_year)"
                                :disabled="invoicedIn(a.fiscal_year) !== undefined"
                                @change="toggleYear(a.fiscal_year)"
                            >
                        </td>
                        <td>
                            {{ a.fiscal_year }}
                            <span v-if="invoicedIn(a.fiscal_year) !== undefined" class="text-muted small ms-2">
                                Incluida en la factura No. {{ invoicedIn(a.fiscal_year) }}
                            </span>
                        </td>
                        <td>{{ formatCurrency(a.total) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="form.errors.years" class="text-danger small mt-1">{{ form.errors.years }}</div>
    </FormPage>
</template>
