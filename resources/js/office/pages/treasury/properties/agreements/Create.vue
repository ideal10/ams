<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import { UiAlert, UiButton, UiCheckbox, UiDateInput, UiInput, UiMoneyInput, UiTable, type UiColumn } from '@ideal10/stylebook';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AgreementController';
import { formatDate } from '@/office/formatting';
import { installmentsMatchTotal, splitInstallments, type AgreementInstallmentDraft } from '@/office/formatting/agreementInstallments';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAccountStatement } from '@/office/types/treasury/PropertyTaxAccountStatement';
import type { Property } from '@/office/types/treasury/Property';
import propertyAgreementsRoutes from '@/routes/office/treasury/properties/agreements';

const { property, accountStatements } = defineProps<{
    property: Property;
    accountStatements: LengthAwarePaginator<PropertyTaxAccountStatement>;
}>();

const statementColumns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'years', label: 'Vigencias', format: (value: Array<number> | undefined) => value?.join(', ') ?? '' },
    { key: 'valid_before', label: 'Válido hasta', format: (value: string | null) => formatDate(value) },
    { key: 'actions', label: '' },
];

const selectedStatement = ref<PropertyTaxAccountStatement | null>(null);

const form = useForm({
    account_statement_id: null as string | null,
    assessment_ids: [] as Array<string>,
    installments: [] as Array<AgreementInstallmentDraft>,
});

const installmentCount = ref(1);

/** What the agreement takes from the statement per year: its whole pesos, without the administrative charge. */
const yearTotals = computed<Record<number, number>>(() => Object.fromEntries(
    (selectedStatement.value?.year_amounts ?? []).map((year) => [year.fiscal_year, Number(year.total) - Number(year.administrative_charge)]),
));

const requiredTotal = computed(() => {
    return selectedStatement.value?.assessments
        ?.filter((a) => form.assessment_ids.includes(String(a.id)))
        .reduce((sum, a) => sum + (yearTotals.value[a.fiscal_year] ?? 0), 0) ?? 0;
});

function generateInstallments() {
    form.installments = splitInstallments(requiredTotal.value, installmentCount.value);
}

function selectStatement(statement: PropertyTaxAccountStatement) {
    selectedStatement.value = statement;
    form.account_statement_id = statement.id ?? null;
    form.assessment_ids = (statement.assessments ?? []).map((a) => String(a.id));
    installmentCount.value = 1;
    form.installments = [{ due_date: '', amount: null }];
    generateInstallments();
}

function addInstallment() {
    form.installments.push({ due_date: '', amount: null });
}

function removeInstallment(index: number) {
    form.installments.splice(index, 1);
}

// Years ticked or unticked change the debt the schedule must cover, so rebuild it.
watch(() => form.assessment_ids.length, () => {
    if (selectedStatement.value) {
        generateInstallments();
    }
});

const installmentsTotal = computed(() => {
    return form.installments.reduce((sum, i) => sum + (i.amount ?? 0), 0);
});

const totalsMatch = computed(() => installmentsMatchTotal(form.installments, requiredTotal.value));
</script>

<template>
    <FormPage create-route="office.treasury.properties.agreements.create" :create-href="propertyAgreementsRoutes.create(property.id!).url" :back-href="propertyAgreementsRoutes.index(property.id!).url" :layout="PropertyTax" title="Crear Acuerdo de Pago" :form="form" @submit="form.post(store(property).url)">

        <template v-if="!selectedStatement">
            <UiAlert tone="info" message="Selecciona el estado de cuenta a partir del cual se creará el acuerdo de pago."></UiAlert>

            <UiTable
                fill
                :columns="statementColumns"
                :rows="accountStatements.data"
                empty="Sin estados de cuenta disponibles. Genera un estado de cuenta para este predio antes de crear un acuerdo."
            >
                <template #cell-actions="{ row }">
                    <UiButton size="sm" label="Seleccionar" @click="selectStatement(row)"></UiButton>
                </template>
            </UiTable>

            <LengthAwarePaginatorLinks v-if="accountStatements.data.length > 0" :paginator="accountStatements"></LengthAwarePaginatorLinks>
        </template>

        <template v-else>
            <UiAlert tone="info">
                <div class="flex items-center justify-between gap-gap">
                    <span>Estado de cuenta #{{ selectedStatement.consecutive }} — Valor total: {{ formatCurrency(requiredTotal) }}</span>
                    <UiButton size="sm" label="Cambiar" @click="selectedStatement = null"></UiButton>
                </div>
            </UiAlert>

            <FormSection title="Vigencias incluidas" :cols="1">
                <UiCheckbox
                    v-for="assessment in selectedStatement.assessments"
                    :key="assessment.id"
                    v-model="form.assessment_ids"
                    :value="String(assessment.id)"
                    :label="`${assessment.fiscal_year} — ${formatCurrency(yearTotals[assessment.fiscal_year])}`"
                ></UiCheckbox>
            </FormSection>

            <FormSection title="Cuotas del acuerdo" :cols="1">
                <div class="flex items-end gap-gap">
                    <UiInput v-model.number="installmentCount" type="number" min="1" step="1" label="Número de cuotas"></UiInput>
                    <UiButton
                        size="sm"
                        label="Generar cuotas"
                        :disabled="requiredTotal <= 0 || installmentCount < 1"
                        @click="generateInstallments"
                    ></UiButton>
                </div>

                <div v-for="(installment, index) in form.installments" :key="index" class="flex items-end gap-gap">
                    <UiDateInput
                        v-model="installment.due_date"
                        label="Fecha de vencimiento"
                        :error="(form.errors as Record<string, string>)[`installments.${index}.due_date`]"
                    ></UiDateInput>
                    <UiMoneyInput
                        v-model="installment.amount"
                        label="Valor"
                        :decimals="0"
                        :error="(form.errors as Record<string, string>)[`installments.${index}.amount`]"
                    ></UiMoneyInput>
                    <UiButton
                        variant="danger-outline"
                        size="sm"
                        label="Quitar"
                        :disabled="form.installments.length <= 1"
                        @click="removeInstallment(index)"
                    ></UiButton>
                </div>

                <div>
                    <UiButton size="sm" label="Agregar cuota" @click="addInstallment"></UiButton>
                </div>

                <UiAlert :tone="totalsMatch ? 'success' : 'warning'">
                    Total de cuotas: {{ formatCurrency(installmentsTotal) }} / {{ formatCurrency(requiredTotal) }}
                    <span v-if="!totalsMatch">— debe coincidir con el valor total del acuerdo</span>
                </UiAlert>
            </FormSection>
        </template>
    </FormPage>
</template>
