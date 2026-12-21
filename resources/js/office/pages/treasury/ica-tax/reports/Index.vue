<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { UiBadge, UiButton, UiInput, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import { incomeByActivity, latePayers, nonFilers } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaReportController';
import { show as showTaxpayer } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaTaxpayerController';
import { show as showDeclaration } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaDeclarationController';
import { formatCurrency as formatNumericCurrency } from '@/shared/formatting/numbers';

/** Amounts arrive as decimal strings from the server. */
const formatCurrency = (value: string | number | null | undefined): string => formatNumericCurrency(value as Intl.StringNumericLiteral);

type Row = Record<string, string | number | boolean | null>;

const props = defineProps<{
    report: 'non_filers' | 'late_payers' | 'income_by_activity' | null;
    year: number;
    rows: Row[];
}>();

const year = ref(props.year);

const reports = [
    { key: 'non_filers', label: 'Omisos (sin declaración anual vigente)', route: nonFilers },
    { key: 'late_payers', label: 'Declaraciones con saldo por pagar', route: latePayers },
    { key: 'income_by_activity', label: 'Ingresos e impuesto por actividad', route: incomeByActivity },
] as const;

function open(key: string): void {
    const report = reports.find((item) => item.key === key);

    if (report) {
        router.get(report.route({ query: { year: year.value } }).url);
    }
}

const nonFilerColumns: UiColumn[] = [
    { key: 'identification', label: 'Identificación' },
    { key: 'name', label: 'Nombre' },
    { key: 'registration_number', label: 'Matrícula' },
    { key: 'regime', label: 'Régimen' },
    { key: 'registered_on', label: 'Inscrito' },
];

const latePayerColumns: UiColumn[] = [
    { key: 'taxpayer', label: 'Contribuyente' },
    { key: 'declaration', label: 'Declaración' },
    { key: 'due_on', label: 'Vence' },
    { key: 'total_payable', label: 'Total', align: 'right' },
    { key: 'owed', label: 'Saldo', align: 'right' },
];

const activityColumns: UiColumn[] = [
    { key: 'code', label: 'Código' },
    { key: 'name', label: 'Actividad' },
    { key: 'taxpayers', label: 'Contribuyentes', align: 'right' },
    { key: 'income', label: 'Ingresos gravables', align: 'right' },
    { key: 'tax', label: 'Impuesto', align: 'right' },
];

function total(field: string): number {
    return props.rows.reduce((sum, row) => sum + Number(row[field] ?? 0), 0);
}
</script>

<template>
    <Layout title="Reportes de industria y comercio">
        <div class="flex flex-wrap items-end gap-2">
            <UiInput id="year" v-model.number="year" type="number" min="2000" label="Año gravable" class="w-32"></UiInput>
            <UiButton v-for="item in reports" :key="item.key" :variant="report === item.key ? 'primary' : 'outline'" @click="open(item.key)">{{ item.label }}</UiButton>
        </div>

        <p v-if="!report" class="text-note text-muted">Elija un reporte.</p>

        <UiTable
            v-else-if="report === 'non_filers'"
            :columns="nonFilerColumns"
            :rows="rows"
            :empty="`Todos los inscritos activos declararon el año ${year}.`"
        >
            <template #cell-identification="{ row }"><Link :href="showTaxpayer(String(row.id)).url" class="underline">{{ row.identification }}</Link></template>
            <template #cell-registration_number="{ row }">{{ row.registration_number ?? '—' }}</template>
        </UiTable>

        <UiTable
            v-else-if="report === 'late_payers'"
            :columns="latePayerColumns"
            :rows="rows"
            :totals="rows.length ? { taxpayer: 'Total', owed: formatCurrency(total('owed')) } : undefined"
            :empty="`Sin saldos pendientes para el año ${year}.`"
        >
            <template #cell-taxpayer="{ row }">{{ row.identification }} — {{ row.name }}</template>
            <template #cell-declaration="{ row }">
                <Link :href="showDeclaration(String(row.id)).url" class="underline">{{ row.number ?? '—' }}</Link> {{ row.form_type }}<span v-if="row.period"> / {{ row.period }}</span>
            </template>
            <template #cell-due_on="{ row }">{{ row.due_on ?? '—' }} <UiBadge v-if="row.is_overdue" tone="danger" label="Vencida"></UiBadge></template>
            <template #cell-total_payable="{ row }">{{ formatCurrency(String(row.total_payable)) }}</template>
            <template #cell-owed="{ row }">{{ formatCurrency(String(row.owed)) }}</template>
        </UiTable>

        <UiTable
            v-else
            :columns="activityColumns"
            :rows="rows"
            row-key="code"
            :totals="rows.length ? { code: 'Total', income: formatCurrency(total('income')), tax: formatCurrency(total('tax')) } : undefined"
            :empty="`Sin declaraciones con actividades para el año ${year}.`"
        >
            <template #cell-income="{ row }">{{ formatCurrency(String(row.income)) }}</template>
            <template #cell-tax="{ row }">{{ formatCurrency(String(row.tax)) }}</template>
        </UiTable>
    </Layout>
</template>
