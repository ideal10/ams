<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import { UiAlert, UiButton, UiInput, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import { create, index, preview, store, update } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaDeclarationController';
import { today } from '@/shared/formatting/dates';
import { formatCurrency as formatNumericCurrency } from '@/shared/formatting/numbers';

/** Amounts arrive as decimal strings from the server. */
const formatCurrency = (value: string | number | null | undefined): string => formatNumericCurrency(value as Intl.StringNumericLiteral);
import type { IcaFormLine, IcaLineResult, IcaOption, IcaTaxpayerSummary } from '@/office/types/treasury/IcaTax';

interface DeclarationDraft {
    id: string;
    form_type: string;
    fiscal_year: number;
    period: number | null;
    version: number;
    activity_type: string;
    calculation_mode: string;
    installments: number;
    filed_on: string;
    paid_on: string | null;
    amounts: Record<number, string>;
    manual_amounts: Record<number, string>;
    activities: { economic_activity_id: number | null; income: string }[];
    financial_units: number;
    overrides: Record<number, { amount: string; reason: string }>;
    discount_percentage: string | null;
    interest_percentage: string | null;
    withholdings: WithholdingRow[];
}

interface WithholdingRow {
    identification: string;
    name: string;
    base: string;
    rate_per_mil: string;
    amount: string;
}

const props = defineProps<{
    declaration: DeclarationDraft | null;
    taxpayer: IcaTaxpayerSummary | null;
    taxpayers: IcaTaxpayerSummary[];
    activities: { id: number; code: string; name: string }[];
    formTypes: IcaOption[];
    activityTypes: IcaOption[];
    calculationModes: IcaOption[];
    lines: IcaFormLine[];
    withholdingLines: number[];
}>();

const draft = props.declaration;

const form = useForm({
    taxpayer_id: props.taxpayer?.id ?? '',
    form_type: draft?.form_type ?? 'annual',
    fiscal_year: draft?.fiscal_year ?? Number(today().slice(0, 4)) - 1,
    period: draft?.period ?? '' as number | '',
    activity_type: draft?.activity_type ?? 'commercial',
    calculation_mode: draft?.calculation_mode ?? 'automatic',
    installments: draft?.installments ?? 1,
    filed_on: draft?.filed_on ?? today(),
    paid_on: draft?.paid_on ?? '',
    amounts: { ...(draft?.amounts ?? {}) } as Record<number, string>,
    manual_amounts: { ...(draft?.manual_amounts ?? {}) } as Record<number, string>,
    activities: draft?.activities.length ? draft.activities.map((activity) => ({ ...activity })) : [{ economic_activity_id: null as number | null, income: '' }],
    financial_units: draft?.financial_units ?? 0,
    overrides: { ...(draft?.overrides ?? {}) } as Record<number, { amount: string; reason: string }>,
    discount_percentage: draft?.discount_percentage ?? '',
    interest_percentage: draft?.interest_percentage ?? '',
    withholdings: (draft?.withholdings ?? []).map((row) => ({ ...row, base: row.base ?? '', rate_per_mil: row.rate_per_mil ?? '', amount: row.amount ?? '' })) as WithholdingRow[],
});

const isWithholding = computed(() => form.form_type === 'withholding' || form.form_type === 'self_withholding');
const visibleLines = computed(() => (isWithholding.value ? props.lines.filter((line) => props.withholdingLines.includes(line.line)) : props.lines));

function addWithholding(): void {
    form.withholdings.push({ identification: '', name: '', base: '', rate_per_mil: '', amount: '' });
}

const results = ref<Record<number, IcaLineResult>>({});
const previewError = ref<string | null>(null);
const manual = computed(() => form.calculation_mode === 'manual');

function payload(): Record<string, unknown> {
    const data = form.data() as Record<string, unknown>;
    data.activities = form.activities.filter((activity) => activity.economic_activity_id !== null);
    data.overrides = Object.fromEntries(Object.entries(form.overrides).filter(([, override]) => override.amount !== '' && override.amount !== null));
    data.withholdings = isWithholding.value ? form.withholdings.filter((row) => row.identification !== '') : [];

    if (isWithholding.value) {
        data.activities = [];
        data.amounts = {};
    }

    if (draft !== null) {
        delete data.taxpayer_id;
        delete data.form_type;
        delete data.fiscal_year;
    }

    return data;
}

let timer: ReturnType<typeof setTimeout> | undefined;

async function refreshPreview(): Promise<void> {
    if (!form.taxpayer_id) {
        return;
    }

    const csrfToken = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
    const response = await fetch(preview.url(), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
        body: JSON.stringify({ ...payload(), taxpayer_id: form.taxpayer_id, form_type: form.form_type, fiscal_year: form.fiscal_year }),
    });
    const body = await response.json();

    if (!response.ok) {
        previewError.value = body.message ?? body.error ?? 'No se pudo calcular la declaración.';

        return;
    }

    previewError.value = null;
    results.value = Object.fromEntries((body.lines as IcaLineResult[]).map((line) => [line.line, line]));
}

watch(() => form.data(), () => {
    clearTimeout(timer);
    timer = setTimeout(() => void refreshPreview(), 400);
}, { deep: true, immediate: true });

const taxpayerOptions = computed(() => {
    const options = props.taxpayers.map((option) => ({
        value: option.id,
        label: `${option.identification_number} — ${option.name}${option.registration_number ? ` (${option.registration_number})` : ''}`,
    }));

    if (props.taxpayer && !props.taxpayers.some((option) => option.id === props.taxpayer!.id)) {
        options.push({ value: props.taxpayer.id, label: `${props.taxpayer.identification_number} — ${props.taxpayer.name}` });
    }

    return options;
});

const activityOptions = computed(() => props.activities.map((option) => ({ value: option.id, label: `${option.code} — ${option.name}` })));

const lineColumns: UiColumn[] = [
    { key: 'label', label: 'Renglón' },
    { key: 'amount', label: 'Valor', align: 'right', width: '14rem' },
    { key: 'calculated', label: 'Calculado', align: 'right' },
    { key: 'adjustment', label: 'Ajuste del funcionario' },
];

function overrideError(line: number): string | undefined {
    return form.errors[`overrides.${line}.reason` as keyof typeof form.errors];
}

function override(line: number): { amount: string; reason: string } {
    form.overrides[line] ??= { amount: '', reason: '' };

    return form.overrides[line];
}

function submit(): void {
    form.transform(() => payload());

    if (draft === null) {
        form.post(store.url());
    } else {
        form.put(update.url(draft.id));
    }
}
</script>

<template>
    <FormPage
        create-route="office.treasury.ica_declarations.create"
        :create-href="create().url"
        :back-href="index().url"
        :layout="Layout"
        :title="draft === null ? 'Nueva declaración de industria y comercio' : `Borrador de declaración (versión ${draft.version})`"
        :form="form"
        @submit="submit"
    >
        <FormSection title="Datos generales">
            <FormField id="taxpayer_id" label="Contribuyente" :error="form.errors.taxpayer_id" required :span="2">
                <UiSelect id="taxpayer_id" v-model="form.taxpayer_id" :options="taxpayerOptions" placeholder="Seleccione…" :disabled="draft !== null"></UiSelect>
            </FormField>
            <FormField id="form_type" label="Formulario" :error="form.errors.form_type" required>
                <UiSelect id="form_type" v-model="form.form_type" :options="formTypes" :disabled="draft !== null"></UiSelect>
            </FormField>
            <FormField id="fiscal_year" label="Año gravable" :error="form.errors.fiscal_year" required>
                <UiInput id="fiscal_year" v-model.number="form.fiscal_year" type="number" :disabled="draft !== null"></UiInput>
            </FormField>
            <FormField id="period" label="Periodo" :error="form.errors.period" hint="Solo retenciones y autorretenciones.">
                <UiInput id="period" v-model.number="form.period" type="number" min="1" max="12"></UiInput>
            </FormField>
            <FormField id="activity_type" label="Tipo de actividad" :error="form.errors.activity_type" required>
                <UiSelect id="activity_type" v-model="form.activity_type" :options="activityTypes"></UiSelect>
            </FormField>
            <FormField id="calculation_mode" label="Cálculo" :error="form.errors.calculation_mode" required>
                <UiSelect id="calculation_mode" v-model="form.calculation_mode" :options="calculationModes"></UiSelect>
            </FormField>
            <FormField id="filed_on" label="Fecha de presentación" :error="form.errors.filed_on">
                <UiInput id="filed_on" v-model="form.filed_on" type="date"></UiInput>
            </FormField>
            <FormField id="paid_on" label="Fecha de pago" :error="form.errors.paid_on" hint="Para descuento e intereses; la de presentación si se deja vacía.">
                <UiInput id="paid_on" v-model="form.paid_on" type="date"></UiInput>
            </FormField>
            <FormField id="installments" label="Cuotas" :error="form.errors.installments">
                <UiInput id="installments" v-model.number="form.installments" type="number" min="1"></UiInput>
            </FormField>
            <FormField id="discount_percentage" label="Descuento (%)" :error="form.errors.discount_percentage" hint="Vacío: el del calendario.">
                <UiInput id="discount_percentage" v-model="form.discount_percentage" type="number" step="0.01"></UiInput>
            </FormField>
            <FormField id="interest_percentage" label="Intereses (%)" :error="form.errors.interest_percentage" hint="Solo cuando el año liquida intereses por porcentaje.">
                <UiInput id="interest_percentage" v-model="form.interest_percentage" type="number" step="0.01"></UiInput>
            </FormField>
        </FormSection>

        <FormSection v-if="isWithholding" :title="form.form_type === 'withholding' ? 'Retenciones practicadas' : 'Autorretenciones'">
            <div class="ui-span-full flex flex-col gap-2">
                <div v-for="(row, position) in form.withholdings" :key="position" class="grid grid-cols-12 items-center gap-2">
                    <UiInput v-model="row.identification" class="col-span-2" placeholder="Identificación" :aria-label="`Identificación ${position + 1}`"></UiInput>
                    <UiInput v-model="row.name" class="col-span-4" placeholder="Nombre" :aria-label="`Nombre ${position + 1}`"></UiInput>
                    <UiInput v-model="row.base" type="number" min="0" class="col-span-2" placeholder="Base" :aria-label="`Base ${position + 1}`"></UiInput>
                    <UiInput v-model="row.rate_per_mil" type="number" min="0" step="0.001" class="col-span-1" placeholder="‰" :aria-label="`Tarifa ${position + 1}`"></UiInput>
                    <UiInput v-model="row.amount" type="number" min="0" class="col-span-2" placeholder="Valor retenido" :aria-label="`Valor retenido ${position + 1}`"></UiInput>
                    <UiButton variant="danger-outline" size="sm" class="col-span-1" @click="form.withholdings.splice(position, 1)">Quitar</UiButton>
                </div>
                <p v-if="form.errors.withholdings" class="text-note text-danger-text">{{ form.errors.withholdings }}</p>
                <div>
                    <UiButton size="sm" @click="addWithholding">Agregar fila</UiButton>
                </div>
                <p class="text-note text-muted">Sin valor retenido, se calcula como base × tarifa por mil.</p>
            </div>
        </FormSection>

        <FormSection v-else title="Actividades gravadas">
            <div class="ui-span-full flex flex-col gap-2">
                <div v-for="(activity, position) in form.activities" :key="position" class="grid grid-cols-12 items-center gap-2">
                    <UiSelect
                        :model-value="activity.economic_activity_id ?? ''"
                        :options="activityOptions"
                        placeholder="Seleccione la actividad…"
                        class="col-span-8"
                        :aria-label="`Actividad ${position + 1}`"
                        @update:model-value="activity.economic_activity_id = $event === '' ? null : Number($event)"
                    ></UiSelect>
                    <UiInput v-model="activity.income" type="number" min="0" step="1" class="col-span-3" placeholder="Ingresos gravados" :aria-label="`Ingresos de la actividad ${position + 1}`"></UiInput>
                    <UiButton variant="danger-outline" size="sm" class="col-span-1" @click="form.activities.splice(position, 1)">Quitar</UiButton>
                </div>
                <div>
                    <UiButton size="sm" @click="form.activities.push({ economic_activity_id: null, income: '' })">Agregar actividad</UiButton>
                </div>
            </div>
        </FormSection>

        <UiAlert v-if="previewError" tone="warning">{{ previewError }}</UiAlert>

        <UiTable :columns="lineColumns" :rows="visibleLines" row-key="line">
            <template #cell-label="{ row }">
                <span class="text-muted">{{ row.line }}.</span> {{ row.label }}
            </template>
            <template #cell-amount="{ row }">
                <UiInput v-if="row.input && !isWithholding" v-model="form.amounts[row.line]" type="number" min="0" step="1" class="text-right" :aria-label="`Renglón ${row.line}`"></UiInput>
                <UiInput v-else-if="row.concept && manual" v-model="form.manual_amounts[row.line]" type="number" min="0" step="1" class="text-right" :aria-label="`Renglón ${row.line}`"></UiInput>
                <span v-else>{{ results[row.line] ? formatCurrency(results[row.line].amount) : '—' }}</span>
            </template>
            <template #cell-calculated="{ row }">
                <span class="text-note text-muted">{{ results[row.line] ? formatCurrency(results[row.line].calculated_amount) : '' }}</span>
            </template>
            <template #cell-adjustment="{ row }">
                <div v-if="row.overridable && !(row.concept && manual)" class="flex gap-1">
                    <UiInput v-model="override(row.line).amount" type="number" min="0" step="1" placeholder="Valor" :aria-label="`Ajuste del renglón ${row.line}`"></UiInput>
                    <UiInput v-model="override(row.line).reason" type="text" placeholder="Motivo" :aria-label="`Motivo del ajuste del renglón ${row.line}`"></UiInput>
                </div>
                <p v-if="overrideError(row.line)" class="text-note text-danger-text">{{ overrideError(row.line) }}</p>
            </template>
        </UiTable>
    </FormPage>
</template>
