<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { UiAlert, UiButton, UiCheckbox, UiInput, UiPanel, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import {
    destroyDiscount,
    destroyDueDate,
    installLegacyDefaults,
    storeActivity,
    storeDiscount,
    storeDueDate,
    storeSanctionRule,
    toggleConcept,
    upsertYearSetting,
} from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaTaxSettingsController';
import { today } from '@/shared/formatting/dates';
import { formatCurrency as formatNumericCurrency } from '@/shared/formatting/numbers';

/** Amounts arrive as decimal strings from the server. */
const formatCurrency = (value: string | number | null | undefined): string => formatNumericCurrency(value as Intl.StringNumericLiteral);
import type { IcaOption } from '@/office/types/treasury/IcaTax';

defineProps<{
    yearSettings: { id: number; fiscal_year: number; round_activity_tax: boolean; interest_mode: string; interest_mode_label: string; max_installments: number; notes: string | null }[];
    concepts: {
        id: number;
        code: string;
        name: string;
        form_line: number;
        base: string;
        financiero_code: string | null;
        discount_financiero_code: string | null;
        interest_financiero_code: string | null;
        applies_discount: boolean;
        applies_interest: boolean;
        is_active: boolean;
        confirmed_at: string | null;
        rates: { valid_from_year: number; valid_to_year: number | null; rate: string; divisor: number; minimum_amount: string | null; maximum_amount: string | null; filters: Record<string, unknown> | null }[];
    }[];
    activities: { id: number; code: string; name: string; activity_type: string; is_active: boolean; rates: { valid_from_year: number; valid_to_year: number | null; rate_per_mil: string }[] }[];
    sanctionRules: { id: number; kind: string; name: string; valid_from_year: number; valid_to_year: number | null; base: string; rate: string; per_month: boolean; maximum_rate: string | null; minimum_fiscal_units: string | null; financiero_code: string; statute_reference: string | null; is_active: boolean }[];
    dueDates: { id: number; form_type: string; fiscal_year: number; period: number | null; last_digit_from: number; last_digit_to: number; due_on: string }[];
    discounts: { id: number; form_type: string; fiscal_year: number; paid_until: string; percentage: string; statute_reference: string | null }[];
    formTypes: IcaOption[];
    activityTypes: IcaOption[];
    interestModes: IcaOption[];
    sanctionKinds: IcaOption[];
    sanctionBases: IcaOption[];
    fiscalUnits: { id: number; name: string }[];
}>();

const { can } = usePermissions();
const manage = can('treasury.ica_tax_settings.manage');
const lastYear = Number(today().slice(0, 4)) - 1;

const yearForm = useForm({ fiscal_year: lastYear, round_activity_tax: false, interest_mode: 'daily', max_installments: 1, notes: '' });
const legacyForm = useForm({ from_year: lastYear, minimum_tax: '', billboard_percentage: '15', fire_department_percentage: '', discount_applies: { industria: true, avisos: false, bomberil: false } });
const activityForm = useForm({ code: '', name: '', activity_type: 'commercial', ciiu_version: '4', valid_from_year: lastYear, rate_per_mil: '' });
const sanctionForm = useForm({ kind: 'late_filing', name: 'Extemporaneidad', valid_from_year: lastYear, valid_to_year: null as number | null, base: 'total_tax', rate: '5', per_month: true, maximum_rate: '100', fiscal_unit_id: null as number | null, minimum_fiscal_units: '', financiero_code: '00', statute_reference: 'Art. 641 ET' });
const dueDateForm = useForm({ form_type: 'annual', fiscal_year: lastYear, period: '' as number | '', last_digit_from: 0, last_digit_to: 9, due_on: '' });
const discountForm = useForm({ form_type: 'annual', fiscal_year: lastYear, paid_until: '', percentage: '', statute_reference: '' });

const yearColumns: UiColumn[] = [
    { key: 'fiscal_year', label: 'Año' },
    { key: 'round_activity_tax', label: 'Redondear impuesto por actividad' },
    { key: 'interest_mode_label', label: 'Intereses' },
    { key: 'max_installments', label: 'Cuotas máximas' },
    { key: 'notes', label: 'Notas' },
];
const conceptColumns: UiColumn[] = [
    { key: 'form_line', label: 'Renglón' },
    { key: 'name', label: 'Concepto' },
    { key: 'base', label: 'Base' },
    { key: 'codes', label: 'Códigos Financiero' },
    { key: 'rates', label: 'Tarifas' },
    { key: 'is_active', label: 'Estado' },
    { key: 'actions', label: '', align: 'right' },
];
const activityColumns: UiColumn[] = [
    { key: 'code', label: 'CIIU' },
    { key: 'name', label: 'Actividad' },
    { key: 'activity_type', label: 'Tipo' },
    { key: 'rates', label: 'Tarifa por mil' },
];
const sanctionColumns: UiColumn[] = [
    { key: 'kind', label: 'Tipo' },
    { key: 'name', label: 'Nombre' },
    { key: 'validity', label: 'Vigencia' },
    { key: 'base', label: 'Base' },
    { key: 'rate', label: 'Tarifa' },
    { key: 'financiero_code', label: 'Código' },
    { key: 'statute_reference', label: 'Norma' },
];
const dueDateColumns: UiColumn[] = [
    { key: 'form_type', label: 'Formulario' },
    { key: 'fiscal_year', label: 'Año' },
    { key: 'period', label: 'Periodo' },
    { key: 'digits', label: 'Último dígito' },
    { key: 'due_on', label: 'Vence' },
    { key: 'actions', label: '', align: 'right' },
];
const discountColumns: UiColumn[] = [
    { key: 'form_type', label: 'Formulario' },
    { key: 'fiscal_year', label: 'Año' },
    { key: 'paid_until', label: 'Pagando hasta' },
    { key: 'percentage', label: 'Descuento' },
    { key: 'statute_reference', label: 'Norma' },
    { key: 'actions', label: '', align: 'right' },
];

const reset = (form: { reset: () => void }) => ({ preserveScroll: true, onSuccess: () => form.reset() });
</script>

<template>
    <Layout title="Parámetros de industria y comercio">
        <UiAlert tone="info">
            Las reglas con las que AMS liquida las declaraciones. Un concepto solo entra en la liquidación cuando está activo:
            actívelo cuando Financiero confirme que tiene cuentas para sus códigos.
        </UiAlert>

        <UiPanel title="Años gravables" flush>
            <UiTable :columns="yearColumns" :rows="yearSettings">
                <template #cell-round_activity_tax="{ row }">{{ row.round_activity_tax ? 'Sí' : 'No' }}</template>
            </UiTable>
            <template v-if="manage" #footer>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="yearForm.post(upsertYearSetting.url(), reset(yearForm))">
                    <UiInput id="year_fiscal_year" v-model.number="yearForm.fiscal_year" type="number" label="Año" class="w-28"></UiInput>
                    <UiSelect id="year_interest_mode" v-model="yearForm.interest_mode" :options="interestModes" label="Intereses"></UiSelect>
                    <UiInput id="year_installments" v-model.number="yearForm.max_installments" type="number" min="1" label="Cuotas máximas" class="w-36"></UiInput>
                    <UiCheckbox v-model="yearForm.round_activity_tax" label="Redondear impuesto por actividad"></UiCheckbox>
                    <UiButton type="submit" variant="primary" :disabled="yearForm.processing">Guardar año</UiButton>
                </form>
            </template>
        </UiPanel>

        <UiPanel title="Conceptos" flush>
            <UiTable :columns="conceptColumns" :rows="concepts">
                <template #cell-codes="{ row }">{{ row.financiero_code }} · desc. {{ row.discount_financiero_code ?? '—' }} · int. {{ row.interest_financiero_code ?? '—' }}</template>
                <template #cell-rates="{ row }">
                    <div v-for="rate in row.rates" :key="rate.valid_from_year">
                        Desde {{ rate.valid_from_year }}: {{ rate.rate }}/{{ rate.divisor }}<span v-if="rate.minimum_amount">, mínimo {{ formatCurrency(rate.minimum_amount) }}</span>
                    </div>
                </template>
                <template #cell-is_active="{ row }">
                    {{ row.is_active ? 'Activo' : 'Inactivo' }}
                    <div v-if="row.confirmed_at" class="text-note text-muted">Confirmado {{ row.confirmed_at }}</div>
                </template>
                <template #cell-actions="{ row }">
                    <UiButton v-if="manage" size="sm" @click="router.patch(toggleConcept.url(row.id), {}, { preserveScroll: true })">{{ row.is_active ? 'Desactivar' : 'Activar' }}</UiButton>
                </template>
            </UiTable>
            <template v-if="manage" #footer>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="legacyForm.post(installLegacyDefaults.url(), { preserveScroll: true })">
                    <p class="w-full text-note text-muted">Instala los conceptos de la pantalla de Financiero (industria, avisos y tableros, bomberil) con los valores de tesoparametros.</p>
                    <UiInput id="legacy_from_year" v-model.number="legacyForm.from_year" type="number" label="Desde el año" class="w-32"></UiInput>
                    <UiInput id="legacy_minimum" v-model="legacyForm.minimum_tax" type="number" label="Impuesto mínimo" :error="legacyForm.errors.minimum_tax" class="w-40"></UiInput>
                    <UiInput id="legacy_billboards" v-model="legacyForm.billboard_percentage" type="number" step="0.01" label="Avisos (%)" class="w-32"></UiInput>
                    <UiInput id="legacy_fire" v-model="legacyForm.fire_department_percentage" type="number" step="0.01" label="Bomberil (%)" class="w-32"></UiInput>
                    <div class="flex items-center gap-3 text-note">
                        <span>Descuento sobre:</span>
                        <UiCheckbox v-model="legacyForm.discount_applies.industria" label="industria"></UiCheckbox>
                        <UiCheckbox v-model="legacyForm.discount_applies.avisos" label="avisos"></UiCheckbox>
                        <UiCheckbox v-model="legacyForm.discount_applies.bomberil" label="bomberil"></UiCheckbox>
                    </div>
                    <UiButton type="submit" :disabled="legacyForm.processing">Instalar conceptos de Financiero</UiButton>
                </form>
            </template>
        </UiPanel>

        <UiPanel title="Actividades económicas" flush>
            <UiTable :columns="activityColumns" :rows="activities">
                <template #cell-rates="{ row }"><div v-for="rate in row.rates" :key="rate.valid_from_year">Desde {{ rate.valid_from_year }}: {{ rate.rate_per_mil }} ‰</div></template>
            </UiTable>
            <template v-if="manage" #footer>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="activityForm.post(storeActivity.url(), reset(activityForm))">
                    <UiInput id="activity_code" v-model="activityForm.code" label="CIIU" class="w-28"></UiInput>
                    <UiInput id="activity_name" v-model="activityForm.name" label="Nombre" class="min-w-60 flex-1"></UiInput>
                    <UiSelect id="activity_type" v-model="activityForm.activity_type" :options="activityTypes" label="Tipo"></UiSelect>
                    <UiInput id="activity_year" v-model.number="activityForm.valid_from_year" type="number" label="Desde el año" class="w-32"></UiInput>
                    <UiInput id="activity_rate" v-model="activityForm.rate_per_mil" type="number" step="0.001" label="Tarifa (‰)" class="w-32"></UiInput>
                    <UiButton type="submit" variant="primary" :disabled="activityForm.processing">Guardar actividad</UiButton>
                </form>
            </template>
        </UiPanel>

        <UiPanel title="Sanciones" flush>
            <UiTable :columns="sanctionColumns" :rows="sanctionRules">
                <template #cell-validity="{ row }">{{ row.valid_from_year }}<span v-if="row.valid_to_year"> a {{ row.valid_to_year }}</span></template>
                <template #cell-rate="{ row }">{{ row.rate }} %<span v-if="row.per_month"> por mes</span><span v-if="row.maximum_rate">, hasta {{ row.maximum_rate }} %</span><span v-if="row.minimum_fiscal_units">, mínimo {{ row.minimum_fiscal_units }} UVT</span></template>
            </UiTable>
            <template v-if="manage" #footer>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="sanctionForm.post(storeSanctionRule.url(), { preserveScroll: true })">
                    <UiSelect id="sanction_kind" v-model="sanctionForm.kind" :options="sanctionKinds" label="Tipo"></UiSelect>
                    <UiInput id="sanction_name" v-model="sanctionForm.name" label="Nombre"></UiInput>
                    <UiSelect id="sanction_base" v-model="sanctionForm.base" :options="sanctionBases" label="Base"></UiSelect>
                    <UiInput id="sanction_year" v-model.number="sanctionForm.valid_from_year" type="number" label="Desde el año" class="w-32"></UiInput>
                    <UiInput id="sanction_rate" v-model="sanctionForm.rate" type="number" step="0.01" label="Tarifa (%)" class="w-28"></UiInput>
                    <UiInput id="sanction_max" v-model="sanctionForm.maximum_rate" type="number" step="0.01" label="Tope (%)" class="w-28"></UiInput>
                    <UiSelect
                        id="sanction_unit"
                        :model-value="sanctionForm.fiscal_unit_id ?? ''"
                        :options="fiscalUnits"
                        value-key="id"
                        label-key="name"
                        placeholder="—"
                        label="Unidad mínima"
                        @update:model-value="sanctionForm.fiscal_unit_id = $event === '' ? null : Number($event)"
                    ></UiSelect>
                    <UiInput id="sanction_min" v-model="sanctionForm.minimum_fiscal_units" type="number" step="0.01" label="Mínimo (unidades)" class="w-40"></UiInput>
                    <UiInput id="sanction_code" v-model="sanctionForm.financiero_code" label="Código Financiero" class="w-40"></UiInput>
                    <UiCheckbox v-model="sanctionForm.per_month" label="Por mes o fracción"></UiCheckbox>
                    <UiButton type="submit" variant="primary" :disabled="sanctionForm.processing">Guardar sanción</UiButton>
                </form>
            </template>
        </UiPanel>

        <UiPanel title="Vencimientos" flush>
            <UiTable :columns="dueDateColumns" :rows="dueDates">
                <template #cell-period="{ row }">{{ row.period ?? '—' }}</template>
                <template #cell-digits="{ row }">{{ row.last_digit_from }} a {{ row.last_digit_to }}</template>
                <template #cell-actions="{ row }">
                    <UiButton v-if="manage" variant="danger-outline" size="sm" @click="router.delete(destroyDueDate.url(row.id), { preserveScroll: true })">Eliminar</UiButton>
                </template>
            </UiTable>
            <template v-if="manage" #footer>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="dueDateForm.post(storeDueDate.url(), { preserveScroll: true })">
                    <UiSelect id="due_form" v-model="dueDateForm.form_type" :options="formTypes" label="Formulario"></UiSelect>
                    <UiInput id="due_year" v-model.number="dueDateForm.fiscal_year" type="number" label="Año" class="w-28"></UiInput>
                    <UiInput id="due_period" v-model.number="dueDateForm.period" type="number" label="Periodo" class="w-28"></UiInput>
                    <UiInput id="due_from" v-model.number="dueDateForm.last_digit_from" type="number" min="0" max="9" label="Dígito desde" class="w-32"></UiInput>
                    <UiInput id="due_to" v-model.number="dueDateForm.last_digit_to" type="number" min="0" max="9" label="Dígito hasta" class="w-32"></UiInput>
                    <UiInput id="due_on" v-model="dueDateForm.due_on" type="date" label="Vence" :error="dueDateForm.errors.due_on"></UiInput>
                    <UiButton type="submit" variant="primary" :disabled="dueDateForm.processing">Agregar</UiButton>
                </form>
            </template>
        </UiPanel>

        <UiPanel title="Descuentos por pronto pago" flush>
            <UiTable :columns="discountColumns" :rows="discounts">
                <template #cell-percentage="{ row }">{{ row.percentage }} %</template>
                <template #cell-actions="{ row }">
                    <UiButton v-if="manage" variant="danger-outline" size="sm" @click="router.delete(destroyDiscount.url(row.id), { preserveScroll: true })">Eliminar</UiButton>
                </template>
            </UiTable>
            <template v-if="manage" #footer>
                <form class="flex flex-wrap items-end gap-2" @submit.prevent="discountForm.post(storeDiscount.url(), reset(discountForm))">
                    <UiSelect id="discount_form" v-model="discountForm.form_type" :options="formTypes" label="Formulario"></UiSelect>
                    <UiInput id="discount_year" v-model.number="discountForm.fiscal_year" type="number" label="Año" class="w-28"></UiInput>
                    <UiInput id="discount_until" v-model="discountForm.paid_until" type="date" label="Pagando hasta"></UiInput>
                    <UiInput id="discount_percentage" v-model="discountForm.percentage" type="number" step="0.01" label="Descuento (%)" class="w-32"></UiInput>
                    <UiInput id="discount_statute" v-model="discountForm.statute_reference" label="Norma"></UiInput>
                    <UiButton type="submit" variant="primary" :disabled="discountForm.processing">Agregar</UiButton>
                </form>
            </template>
        </UiPanel>
    </Layout>
</template>
