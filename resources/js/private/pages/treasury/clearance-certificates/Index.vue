<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { formatDate, formatMainOwner } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxClearanceCertificate } from '@/private/types/treasury/PropertyTaxClearanceCertificate';
import type { Property } from '@/private/types/treasury/Property';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import { show, download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ClearanceCertificateController';

type ClearanceCertificateWithProperty = PropertyTaxClearanceCertificate & { property?: Property };

defineProps<{
    clearanceCertificates: LengthAwarePaginator<ClearanceCertificateWithProperty>;
}>();

const { state } = useTableState();

const subRoutePrefix = 'private.treasury.properties.clearance_certificates';

const { can } = usePermissions();
</script>

<template>
    <Layout title="Paz y Salvos">
        <template #actions>
            <ActionButtons
                :enable-create="can('treasury.clearance_certificates.create')"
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
        </ResourceFilters>

        <ResourceTable
            :paginator="clearanceCertificates"
            empty-title="Sin paz y salvos generados"
            empty-message="Genera un paz y salvo desde el detalle de un predio."
        >
            <template #headers>
                <th>#</th>
                <th>Fecha de Elaboración</th>
                <th>Código Catastro</th>
                <th>Contribuyente</th>
                <th>Dirección</th>
                <th>Propósito</th>
                <th>Válido Hasta</th>
                <th>Recibo de Caja</th>
                <th>Estado</th>
                <th>Acción</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="certificate in items" :key="certificate.id"
                    :class="{ 'table-secondary': certificate.deleted_at }">
                    <td>{{ certificate.consecutive }}</td>
                    <td>{{ formatDate(certificate.created_at) }}</td>
                    <td>{{ certificate.property?.cadastral_code ?? '—' }}</td>
                    <td>{{ formatMainOwner(certificate.property?.latest_main_owner) }}</td>
                    <td>{{ certificate.property?.latest_record?.address ?? '—' }}</td>
                    <td>{{ certificate.purpose ?? '—' }}</td>
                    <td>{{ formatDate(certificate.valid_until) }}</td>
                    <td>—</td>
                    <td>
                        <StatusBadge
                            :label="certificate.deleted_at ? 'Anulado' : 'Activo'"
                            :variant="certificate.deleted_at ? 'secondary' : 'primary'"
                        ></StatusBadge>
                    </td>
                    <td class="text-end text-nowrap">
                        <template v-if="certificate.property">
                            <Link
                                :href="show({ property: certificate.property!, clearance_certificate: certificate }).url"
                                class="btn btn-sm btn-outline-secondary"
                            >Ver</Link>
                            <a
                                :href="download({ property: certificate.property!, clearance_certificate: certificate }).url"
                                class="btn btn-sm btn-outline-primary ms-1"
                            >PDF</a>
                        </template>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
