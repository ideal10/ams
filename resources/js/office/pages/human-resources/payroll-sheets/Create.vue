<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import { UiAlert, UiFileInput, UiSelect } from '@ideal10/stylebook';
import { store } from '@/actions/App/Office/Http/Controllers/HumanResources/PayrollSheetController';
import { monthList } from '@/office/formatting';
import payrollSheetsRoutes from '@/routes/office/payroll_sheets';

const { fiscalYears, openYearsError, format } = defineProps<{
    fiscalYears: Array<{ value: number; name: number }>;
    /** Why the open years are not known; nothing can be saved then. */
    openYearsError: string | null;
    format: string;
}>();

const months = monthList();

const fiscalYearOptions = fiscalYears.map((year) => ({ value: year.value, label: String(year.name) }));
const monthOptions = months.map((month) => ({ value: month.value, label: month.name }));

const form = useForm({
    fiscal_year: null as number | null,
    month: null as number | null,
    file: null as File | null,
});

function submit() {
    form.post(store().url);
}
</script>

<template>
    <FormPage create-route="office.payroll_sheets.create" :create-href="payrollSheetsRoutes.create().url" :back-href="payrollSheetsRoutes.index().url" title="Cargar Planilla de Nómina" :form="form" :submit-disabled="openYearsError !== null" @submit="submit">
        <UiAlert v-if="openYearsError" tone="danger">{{ openYearsError }}</UiAlert>

        <UiAlert tone="info">
            <strong>Operador de planilla configurado: {{ format }}</strong>
        </UiAlert>

        <FormSection>
            <UiSelect
                id="fiscal_year"
                label="Vigencia (año de pensión)"
                :model-value="form.fiscal_year ?? ''"
                :options="fiscalYearOptions"
                :error="form.errors.fiscal_year"
                required
                @update:model-value="(value) => (form.fiscal_year = value === '' || value === null ? null : Number(value))"
            ></UiSelect>

            <UiSelect
                id="month"
                label="Mes de pensión"
                :model-value="form.month ?? ''"
                :options="monthOptions"
                :error="form.errors.month"
                required
                @update:model-value="(value) => (form.month = value === '' || value === null ? null : Number(value))"
            ></UiSelect>

            <UiFileInput
                id="file"
                v-model="form.file"
                label="Archivo Excel (.xls, .xlsx)"
                accept=".xls,.xlsx"
                :error="form.errors.file"
                required
            ></UiFileInput>
        </FormSection>

        <UiAlert v-if="(form.errors as Record<string, string>).parse" tone="danger">
            {{ (form.errors as Record<string, string>).parse }}
        </UiAlert>
    </FormPage>
</template>
