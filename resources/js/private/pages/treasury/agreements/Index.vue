<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { formatDate } from '@/private/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAgreement } from '@/private/types/treasury/PropertyTaxAgreement';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import { exportMethod as exportAgreements, show } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AgreementController';

defineProps<{
    agreements: LengthAwarePaginator<PropertyTaxAgreement>;
}>();

const { state } = useTableState({ status: undefined, from: undefined, to: undefined });

const exportUrl = computed(() => exportAgreements({
    query: { search: state.value.search, status: state.value.status, from: state.value.from, to: state.value.to },
}).url);

const subRoutePrefix = 'private.treasury.properties.agreements';

const { can } = usePermissions();
</script>

<template>
    <Layout title="Acuerdos de Pago">
        <template #actions>
            <ActionButtons
                :enable-create="can('treasury.agreements.create')"
                disable-go-back
                @create="router.get(propertiesIndex({ mergeQuery: { to_route: subRoutePrefix + '.create' }}))"
            ></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField
                id="filter-search"
                v-model="state.search"
                label="Buscar"
                type="search"
                placeholder="Consecutivo, código catastral, contribuyente, documento o dirección"
            ></FilterField>
            <div class="col-12 col-sm-auto">
                <label class="field-label" for="filter-status">Estado</label>
                <select id="filter-status" v-model="state.status" class="form-select form-select-sm">
                    <option :value="undefined">Todos</option>
                    <option value="active">Vigente</option>
                    <option value="paid">Pagado</option>
                    <option value="annulled">Anulado</option>
                </select>
            </div>
            <FilterField id="filter-from" v-model="state.from" label="Desde" type="date"></FilterField>
            <FilterField id="filter-to" v-model="state.to" label="Hasta" type="date"></FilterField>
            <div v-if="can('treasury.agreements.download')" class="col-12 col-sm-auto align-self-end">
                <a :href="exportUrl" class="btn btn-sm btn-outline-primary">Exportar Excel</a>
            </div>
        </ResourceFilters>

        <ResourceTable
            :paginator="agreements"
            empty-title="Sin acuerdos de pago registrados."
        >
            <template #headers>
                <th>#</th>
                <th>Predio</th>
                <th>Vigencias</th>
                <th>Valor total</th>
                <th>Cuotas pagadas</th>
                <th>Abonado</th>
                <th>Saldo</th>
                <th>Fecha</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="agreement in items" :key="agreement.id"
                    :class="{ 'table-secondary': agreement.annulled_at }">
                    <td>{{ agreement.consecutive }}</td>
                    <td>{{ agreement.property?.cadastral_code ?? '—' }}</td>
                    <td>{{ agreement.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(agreement.total_amount) }}</td>
                    <td>{{ agreement.paid_installments_count ?? 0 }} / {{ agreement.installments_count ?? 0 }}</td>
                    <td>{{ formatCurrency(Number(agreement.paid_amount ?? 0)) }}</td>
                    <td>{{ formatCurrency(Number(agreement.total_amount) - Number(agreement.paid_amount ?? 0)) }}</td>
                    <td>{{ formatDate(agreement.agreed_at) }}</td>
                    <td>
                        <StatusBadge
                            :label="agreement.annulled_at ? 'Anulado' : (agreement.paid_at ? 'Pagado' : 'Vigente')"
                            :variant="agreement.annulled_at ? 'secondary' : (agreement.paid_at ? 'primary' : 'success')"
                        ></StatusBadge>
                    </td>
                    <td class="text-end">
                        <Link
                            v-if="agreement.property"
                            :href="show({ property: agreement.property!, agreement }).url"
                            class="btn btn-sm btn-outline-secondary"
                        >Ver</Link>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
