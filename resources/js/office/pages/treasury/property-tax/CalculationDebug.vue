<script setup lang="ts">
import { reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiCheckbox, UiDateInput, UiInput, UiPanel, UiTable } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import { show } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/CalculationDebugController';
import PropertyPickerModal from '@/office/components/property/PropertyPickerModal.vue';

type Json = Record<string, any>;

type YearReport = {
    fiscal_year: number;
    status: 'calculated' | 'error';
    error: string | null;
    record: Json;
    is_paid: boolean;
    is_settled: boolean;
    versions: Array<{ id: string; created_at: string | null; paid_at: string | null; is_used: boolean }>;
    context: Json | null;
    totals: Record<string, string> | null;
    details: Json[];
    persisted_assessment: { id: string; total: string; created_at: string | null } | null;
};

/** Both are null on the entry page, until a property is picked. */
const { property, inspection } = defineProps<{
    property: { id: string; cadastral_code: string; registration_number: string | null } | null;
    inspection: {
        now: string;
        to: string;
        options: Record<string, boolean>;
        years: YearReport[];
    } | null;
}>();

const pickingProperty = ref(property === null);

const form = reactive({
    now: inspection?.now.slice(0, 10) ?? '',
    to: inspection?.to.slice(0, 10) ?? '',
    interest_enabled: inspection?.options.interest_enabled ?? true,
    incentive_discount_enabled: inspection?.options.incentive_discount_enabled ?? true,
    interest_discount_enabled: inspection?.options.interest_discount_enabled ?? true,
    years: '',
});

function run() {
    if (!property) {
        return;
    }

    const years = form.years
        .split(/[\s,]+/)
        .filter((y) => /^\d{4}$/.test(y))
        .map(Number);

    router.get(
        show(property.id).url,
        {
            now: form.now || undefined,
            to: form.to || undefined,
            interest_enabled: form.interest_enabled ? 1 : 0,
            incentive_discount_enabled: form.incentive_discount_enabled ? 1 : 0,
            interest_discount_enabled: form.interest_discount_enabled ? 1 : 0,
            years: years.length ? years : undefined,
        },
        { preserveScroll: true, preserveState: true },
    );
}

const totalLabels: Record<string, string> = {
    value: 'Impuesto',
    incentive_discount: 'Dto. incentivo',
    interest: 'Intereses',
    interest_discount: 'Dto. interés',
    total: 'Total',
};

// Debug screen: show the exact decimal string the calculator produced, without whole-peso rounding.
const money = (value: string | null | undefined) => (value === null || value === undefined ? '—' : `$ ${value}`);

const detailColumns = [
    { key: 'type', label: 'Concepto' },
    { key: 'rate', label: 'Tarifa' },
    { key: 'gross_value', label: 'Bruto' },
    { key: 'value', label: 'Valor' },
    { key: 'incentive_discount', label: 'Dto. incentivo' },
    { key: 'net_value', label: 'Neto' },
    { key: 'interest', label: 'Intereses' },
    { key: 'interest_discount', label: 'Dto. interés' },
    { key: 'total', label: 'Total' },
    { key: 'caps', label: 'Topes' },
];

const optionalMoney = (value: string | null | undefined) => (value === null ? '—' : money(value));

const pretty = (value: unknown) => JSON.stringify(value, null, 2);
</script>

<template>
    <Layout title="Depuración del cálculo predial">
        <UiAlert tone="warning">
            Pantalla de desarrollo: calcula todas las vigencias del predio (pagadas o no) sin guardar nada.
        </UiAlert>

        <PropertyPickerModal v-model="pickingProperty" :target-url="(picked) => show(picked.id).url"></PropertyPickerModal>

        <div v-if="!property || !inspection" class="flex flex-col items-center gap-2 py-8 text-muted">
            <p>Seleccione el predio cuyo cálculo quiere revisar.</p>
            <UiButton variant="primary" size="sm" @click="pickingProperty = true">Seleccionar predio</UiButton>
        </div>

        <template v-else>
            <UiPanel :title="`Predio ${property.cadastral_code}`">
                <template #actions>
                    <UiButton size="sm" @click="pickingProperty = true">Cambiar predio</UiButton>
                </template>
                <form class="grid grid-cols-1 items-end gap-gap md:grid-cols-4" @submit.prevent="run">
                    <UiDateInput id="dbg-now" v-model="form.now" label="Fecha de cálculo (now)"></UiDateInput>
                    <UiDateInput id="dbg-to" v-model="form.to" label="Intereses hasta (to)"></UiDateInput>
                    <UiInput id="dbg-years" v-model="form.years" label="Vigencias a mostrar" placeholder="todas (ej. 2022, 2023)"></UiInput>
                    <div class="flex flex-col gap-1">
                        <UiCheckbox id="dbg-interest" v-model="form.interest_enabled" label="Intereses"></UiCheckbox>
                        <UiCheckbox id="dbg-incentive" v-model="form.incentive_discount_enabled" label="Descuento por incentivo"></UiCheckbox>
                        <UiCheckbox id="dbg-interest-discount" v-model="form.interest_discount_enabled" label="Descuento de intereses"></UiCheckbox>
                    </div>
                    <div class="md:col-span-4">
                        <UiButton type="submit" variant="primary" size="sm">Calcular</UiButton>
                    </div>
                </form>
            </UiPanel>

            <UiPanel v-for="year in inspection.years" :key="year.fiscal_year">
                <template #title>
                    <span class="flex flex-wrap items-center gap-2">
                        Vigencia {{ year.fiscal_year }}
                        <UiBadge v-if="year.is_paid" tone="success" label="Pagada"></UiBadge>
                        <UiBadge v-if="year.is_settled" tone="info" label="Saldada"></UiBadge>
                        <UiBadge v-else tone="neutral" label="Pendiente"></UiBadge>
                        <UiBadge v-if="year.status === 'error'" tone="danger" label="Error"></UiBadge>
                        <UiBadge v-if="year.versions.length > 1" tone="info" :label="`${year.versions.length} versiones`"></UiBadge>
                    </span>
                </template>
                <template v-if="year.totals" #actions>
                    <strong>{{ money(year.totals.total) }}</strong>
                </template>

                <div class="flex flex-col gap-2">
                    <UiAlert v-if="year.error" tone="danger">{{ year.error }}</UiAlert>

                    <template v-if="year.totals && year.context">
                        <UiTable :columns="detailColumns" :rows="year.details" row-key="type">
                            <template #cell-rate="{ row }">{{ row.concept_rate.value }} / {{ row.concept_rate.divisor }}</template>
                            <template #cell-gross_value="{ row }">{{ money(row.gross_value) }}</template>
                            <template #cell-value="{ row }">{{ money(row.value) }}</template>
                            <template #cell-incentive_discount="{ row }">{{ optionalMoney(row.incentive_discount) }}</template>
                            <template #cell-net_value="{ row }">{{ money(row.net_value) }}</template>
                            <template #cell-interest="{ row }">{{ optionalMoney(row.interest) }}</template>
                            <template #cell-interest_discount="{ row }">{{ optionalMoney(row.interest_discount) }}</template>
                            <template #cell-total="{ row }"><strong>{{ money(row.total) }}</strong></template>
                            <template #cell-caps="{ row }">
                                <span v-if="!row.applied_caps.length">—</span>
                                <UiBadge v-for="(cap, i) in row.applied_caps" :key="i" tone="warning" :label="cap.label"></UiBadge>
                            </template>
                        </UiTable>

                        <p class="flex flex-wrap gap-x-4 font-semibold">
                            <span v-for="(label, key) in totalLabels" :key="key">{{ label }}: {{ money(year.totals[key]) }}</span>
                        </p>

                        <p class="text-muted">
                            Vigencia anterior usada como base de topes:
                            <strong>{{ year.context.previous_year?.fiscal_year ?? 'ninguna (sin topes)' }}</strong>
                            · Estatuto: <strong>{{ year.context.statute.name }}</strong>
                            · Intereses {{ year.context.flags.interest_enabled ? 'activos' : 'inactivos' }}
                            <template v-if="year.context.interest">
                                ({{ year.context.interest.days_of_delay }} días de mora)
                            </template>
                            · Dto. incentivo {{ year.context.flags.incentive_discount_enabled ? 'activo' : 'inactivo' }}
                            · Dto. interés {{ year.context.flags.interest_discount_enabled ? 'activo' : 'inactivo' }}
                        </p>
                        <p v-if="year.persisted_assessment" class="text-muted">
                            Liquidación guardada: {{ money(year.persisted_assessment.total) }}
                            ({{ year.persisted_assessment.created_at }})
                            <UiBadge
                                v-if="year.persisted_assessment.total !== year.totals.total"
                                tone="warning"
                                label="difiere del cálculo actual"
                            ></UiBadge>
                        </p>
                    </template>

                    <details>
                        <summary class="cursor-pointer">Registro del predio y versiones</summary>
                        <pre class="overflow-auto">{{ pretty({ record: year.record, versions: year.versions }) }}</pre>
                    </details>
                    <details v-if="year.context">
                        <summary class="cursor-pointer">Contexto resuelto (estatuto, conceptos, descuentos, intereses)</summary>
                        <pre class="overflow-auto">{{ pretty(year.context) }}</pre>
                    </details>
                    <details v-if="year.details.length">
                        <summary class="cursor-pointer">Detalles completos (JSON)</summary>
                        <pre class="overflow-auto">{{ pretty(year.details) }}</pre>
                    </details>
                </div>
            </UiPanel>

            <p v-if="!inspection.years.length" class="text-muted">El predio no tiene registros para las vigencias solicitadas.</p>
        </template>
    </Layout>
</template>
