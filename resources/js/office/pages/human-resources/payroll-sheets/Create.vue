<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import { store } from '@/actions/App/Office/Http/Controllers/HumanResources/PayrollSheetController';
import { monthList } from '@/office/formatting';
import payrollSheetsRoutes from '@/routes/office/payroll_sheets';

const { fiscalYears, format } = defineProps<{
    fiscalYears: Array<{ value: number; name: number }>;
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
    <FormPage create-route="office.payroll_sheets.create" :create-href="payrollSheetsRoutes.create().url" :back-href="payrollSheetsRoutes.index().url" title="Cargar Planilla de Nómina" :form="form" @submit="submit">
        <div class="alert alert-info">
            <strong>Operador de planilla configurado: {{ format }}</strong>
        </div>

        <FormSection>
            <FormField id="fiscal_year" label="Vigencia (año de pensión)" :error="form.errors.fiscal_year" required>
                <SelectInput
                    id="fiscal_year"
                    :model-value="form.fiscal_year"
                    :options="fiscalYearOptions"
                    :error="form.errors.fiscal_year"
                    @update:model-value="(value) => (form.fiscal_year = value === null ? null : Number(value))"
                ></SelectInput>
            </FormField>

            <FormField id="month" label="Mes de pensión" :error="form.errors.month" required>
                <SelectInput
                    id="month"
                    :model-value="form.month"
                    :options="monthOptions"
                    :error="form.errors.month"
                    @update:model-value="(value) => (form.month = value === null ? null : Number(value))"
                ></SelectInput>
            </FormField>

            <FormField id="file" label="Archivo Excel (.xls, .xlsx)" :error="form.errors.file" required>
                <input id="file" type="file" class="form-control" :class="{ 'is-invalid': form.errors.file }"
                    @input="form.file = ($event.target as HTMLInputElement).files?.[0] ?? null">
            </FormField>
        </FormSection>

        <div v-if="(form.errors as Record<string, string>).parse" class="alert alert-danger mt-3">
            {{ (form.errors as Record<string, string>).parse }}
        </div>
    </FormPage>
</template>
