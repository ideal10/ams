<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import DateInput from '@/office/components/forms/inputs/DateInput.vue';
import MoneyInput from '@/office/components/forms/inputs/MoneyInput.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AgreementController';
import { formatDate } from '@/office/formatting';
import { installmentsMatchTotal, splitInstallments } from '@/office/formatting/agreementInstallments';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAccountStatement } from '@/office/types/treasury/PropertyTaxAccountStatement';
import type { Property } from '@/office/types/treasury/Property';
import propertyAgreementsRoutes from '@/routes/office/treasury/properties/agreements';

const { property, accountStatements } = defineProps<{
    property: Property;
    accountStatements: LengthAwarePaginator<PropertyTaxAccountStatement>;
}>();

const page = usePage<{ errors: Record<string, string> }>();

const selectedStatement = ref<PropertyTaxAccountStatement | null>(null);

const form = useForm({
    account_statement_id: null as string | null,
    assessment_ids: [] as Array<string>,
    installments: [] as Array<{ due_date: string | null; amount: number | null }>,
});

const installmentCount = ref(1);

const requiredTotal = computed(() => {
    return selectedStatement.value?.assessments
        ?.filter((a) => form.assessment_ids.includes(String(a.id)))
        .reduce((sum, a) => sum + Number(a.total), 0) ?? 0;
});

function generateInstallments() {
    form.installments = splitInstallments(requiredTotal.value, installmentCount.value);
}

function selectStatement(statement: PropertyTaxAccountStatement) {
    selectedStatement.value = statement;
    form.account_statement_id = statement.id ?? null;
    form.assessment_ids = (statement.assessments ?? []).map((a) => String(a.id));
    installmentCount.value = 1;
    form.installments = [{ due_date: null, amount: null }];
    generateInstallments();
}

function addInstallment() {
    form.installments.push({ due_date: null, amount: null });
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
        <ErrorAlert v-if="page.props.errors?.error" :message="page.props.errors.error"></ErrorAlert>

        <div v-if="!selectedStatement">
            <div class="alert alert-info">
                Selecciona el estado de cuenta a partir del cual se creará el acuerdo de pago.
            </div>

            <ResourceTable
                :paginator="accountStatements"
                empty-title="Sin estados de cuenta disponibles"
                empty-message="Genera un estado de cuenta para este predio antes de crear un acuerdo."
            >
                <template #headers>
                    <th>#</th>
                    <th>Vigencias</th>
                    <th>Válido hasta</th>
                    <th></th>
                </template>
                <template #rows="{ items }">
                    <tr v-for="statement in items" :key="statement.id">
                        <td>{{ statement.consecutive }}</td>
                        <td>{{ statement.years?.join(', ') }}</td>
                        <td>{{ formatDate(statement.valid_before) }}</td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-primary" @click="selectStatement(statement)">
                                Seleccionar
                            </button>
                        </td>
                    </tr>
                </template>
            </ResourceTable>
        </div>

        <template v-else>
            <div class="alert alert-info d-flex justify-content-between align-items-center">
                <span>Estado de cuenta #{{ selectedStatement.consecutive }} — Valor total: {{ formatCurrency(requiredTotal) }}</span>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="selectedStatement = null">
                    Cambiar
                </button>
            </div>

            <FormSection title="Vigencias incluidas">
                <div v-for="assessment in selectedStatement.assessments" :key="assessment.id" class="col-12">
                    <div class="form-check">
                        <input
                            :id="`assessment_${assessment.id}`"
                            v-model="form.assessment_ids"
                            class="form-check-input"
                            type="checkbox"
                            :value="String(assessment.id)"
                        >
                        <label class="form-check-label" :for="`assessment_${assessment.id}`">
                            {{ assessment.fiscal_year }} — {{ formatCurrency(assessment.total) }}
                        </label>
                    </div>
                </div>
            </FormSection>

            <FormSection title="Cuotas del acuerdo">
                <div class="col-12">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-4">
                            <label class="field-label" for="installment_count">Número de cuotas</label>
                            <input
                                id="installment_count"
                                v-model.number="installmentCount"
                                type="number"
                                min="1"
                                step="1"
                                class="form-control form-control-sm"
                            >
                        </div>
                        <div class="col-md-4">
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-primary"
                                :disabled="requiredTotal <= 0 || installmentCount < 1"
                                @click="generateInstallments"
                            >
                                Generar cuotas
                            </button>
                        </div>
                    </div>
                </div>

                <div v-for="(installment, index) in form.installments" :key="index" class="col-12">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-5">
                            <label class="field-label" :for="`due_date_${index}`">Fecha de vencimiento</label>
                            <DateInput
                                :id="`due_date_${index}`"
                                v-model="installment.due_date"
                                :error="(form.errors as Record<string, string>)[`installments.${index}.due_date`]"
                            ></DateInput>
                        </div>
                        <div class="col-md-5">
                            <label class="field-label" :for="`amount_${index}`">Valor</label>
                            <MoneyInput
                                :id="`amount_${index}`"
                                v-model="installment.amount"
                                :error="(form.errors as Record<string, string>)[`installments.${index}.amount`]"
                            ></MoneyInput>
                        </div>
                        <div class="col-md-2">
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-danger"
                                :disabled="form.installments.length <= 1"
                                @click="removeInstallment(index)"
                            >
                                Quitar
                            </button>
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="addInstallment">
                        Agregar cuota
                    </button>
                </div>

                <div class="col-12">
                    <div :class="['alert', totalsMatch ? 'alert-success' : 'alert-warning']">
                        Total de cuotas: {{ formatCurrency(installmentsTotal) }} / {{ formatCurrency(requiredTotal) }}
                        <span v-if="!totalsMatch">— debe coincidir con el valor total del acuerdo</span>
                    </div>
                </div>
            </FormSection>
        </template>
    </FormPage>
</template>
