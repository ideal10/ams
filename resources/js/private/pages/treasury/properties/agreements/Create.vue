<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import DateInput from '@/private/components/forms/inputs/DateInput.vue';
import MoneyInput from '@/private/components/forms/inputs/MoneyInput.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ErrorAlert from '@/private/components/state/ErrorAlert.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AgreementController';
import { formatDate } from '@/private/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAccountStatement } from '@/private/types/treasury/PropertyTaxAccountStatement';
import type { Property } from '@/private/types/treasury/Property';

const { property, accountStatements } = defineProps<{
    property: Property;
    accountStatements: LengthAwarePaginator<PropertyTaxAccountStatement>;
}>();

const page = usePage<{ errors: Record<string, string> }>();

const selectedStatement = ref<PropertyTaxAccountStatement | null>(null);

const requiredTotal = computed(() => {
    return selectedStatement.value?.assessments?.reduce((sum, a) => sum + a.total, 0) ?? 0;
});

const form = useForm({
    account_statement_id: null as string | null,
    installments: [] as Array<{ due_date: string | null; amount: number | null }>,
});

function selectStatement(statement: PropertyTaxAccountStatement) {
    selectedStatement.value = statement;
    form.account_statement_id = statement.id ?? null;
    form.installments = [{ due_date: null, amount: null }];
}

function addInstallment() {
    form.installments.push({ due_date: null, amount: null });
}

function removeInstallment(index: number) {
    form.installments.splice(index, 1);
}

const installmentsTotal = computed(() => {
    return form.installments.reduce((sum, i) => sum + (i.amount ?? 0), 0);
});

const totalsMatch = computed(() => installmentsTotal.value === requiredTotal.value);
</script>

<template>
    <FormPage :layout="PropertyTax" title="Crear Acuerdo de Pago" :form="form" @submit="form.post(store(property).url)">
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

            <FormSection title="Cuotas del acuerdo">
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
