<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { formatDate, formatCurrency, formatMainOwner, formatYears } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import { exemptionKindLabels, type PropertyTaxExemption, type PropertyTaxExemptionKind } from '@/office/types/treasury/PropertyTaxExemption';
import { index as propertiesIndex } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyController';
import { show, download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ExemptionController';

defineProps<{
    exemptions: LengthAwarePaginator<PropertyTaxExemption>;
}>();

const { state } = useTableState();

const subRoutePrefix = 'office.treasury.properties.exemptions';

const { can } = usePermissions();
</script>

<template>
    <Layout title="Exoneraciones y Exentos">
        <template #actions>
            <ActionButtons
                :enable-create="can('treasury.exemptions.create')"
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
        </ResourceFilters>

        <ResourceTable :paginator="exemptions" empty-title="Sin exoneraciones ni exentos registrados.">
            <template #headers>
                <th>#</th>
                <th>Tipo</th>
                <th>Registrada</th>
                <th>Código Catastro</th>
                <th>Contribuyente</th>
                <th>Dirección</th>
                <th>Vigencias</th>
                <th>Monto</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="item in items" :key="item.id" :class="{ 'table-secondary': item.deleted_at }">
                    <td>{{ item.consecutive }}</td>
                    <td>{{ exemptionKindLabels[item.kind as PropertyTaxExemptionKind] }}</td>
                    <td>{{ formatDate(item.created_at) }}</td>
                    <td>{{ item.property?.cadastral_code ?? '—' }}</td>
                    <td>{{ formatMainOwner(item.property?.latest_main_owner) }}</td>
                    <td>{{ item.property?.latest_record?.address ?? '—' }}</td>
                    <td class="small text-muted text-nowrap">{{ formatYears(item.years) }}</td>
                    <td>{{ formatCurrency(item.amount) }}</td>
                    <td>
                        <StatusBadge
                            :label="item.deleted_at ? 'Anulado' : 'Activo'"
                            :variant="item.deleted_at ? 'secondary' : 'primary'"
                        ></StatusBadge>
                    </td>
                    <td class="text-end text-nowrap">
                        <template v-if="item.property">
                            <Link :href="show({ property: item.property!, exemption: item }).url" class="btn btn-sm btn-outline-secondary">
                                Ver
                            </Link>
                            <a :href="download({ property: item.property!, exemption: item }).url" class="btn btn-sm btn-outline-primary ms-1">
                                PDF
                            </a>
                        </template>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
