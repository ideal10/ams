<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiButton, UiEmpty, UiFormGrid, UiTabs } from '@ideal10/stylebook';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import InlineToggle from '@/office/components/status/InlineToggle.vue';
import InfoCard from '@/office/components/layout/InfoCard.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { mainOwnerToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyController';
import { show as showInvoice } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import { show as showAuthorizedInvoice } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';
import {
    formatCurrency,
    formatFloat,
    formatDate,
    formatRecordEconomicDestination,
    formatRecordArea,
} from '@/office/formatting';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyRecord } from '@/office/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/office/types/treasury/PropertyOwner';
import type { PropertyTaxInvoice } from '@/office/types/treasury/PropertyTaxInvoice';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

const { property, invoices } = defineProps<{
    property: Property;
    records: LengthAwarePaginator<PropertyRecord>;
    owners: LengthAwarePaginator<PropertyOwner>;
    /** Left out where the invoices tab makes no sense, such as while creating a document. */
    invoices?: LengthAwarePaginator<PropertyTaxInvoice>;
}>();

const tab = ref<'general' | 'records' | 'owners' | 'invoices'>('general');

const tabs = [
    { key: 'general', label: 'General' },
    { key: 'records', label: 'Histórico Predial' },
    { key: 'owners', label: 'Histórico de Propietarios' },
    ...(invoices ? [{ key: 'invoices', label: 'Facturas' }] : []),
];

/** Regular and authorized invoices are listed together; each opens its own page. */
function invoiceUrl(invoice: PropertyTaxInvoice): string {
    return invoice.kind === 'authorized_invoice'
        ? showAuthorizedInvoice({ property: property.id!, authorized_invoice: invoice.id! }).url
        : showInvoice({ property: property.id!, invoice: invoice.id! }).url;
}

const params = new URLSearchParams(window.location.search);
const recordYear = ref<string | undefined>(params.get('record_year') ?? undefined);
const ownerYear = ref<string | undefined>(params.get('owner_year') ?? undefined);
const ownerOrder = ref<string | undefined>(params.get('owner_order') ?? undefined);
const ownerName = ref<string | undefined>(params.get('owner_name') ?? undefined);
const ownerDocument = ref<string | undefined>(params.get('owner_document') ?? undefined);

function reloadRecords() {
    router.reload({ data: { record_year: recordYear.value, records: undefined } });
}

function reloadOwners() {
    router.reload({
        data: {
            owner_year: ownerYear.value,
            owner_order: ownerOrder.value,
            owner_name: ownerName.value,
            owner_document: ownerDocument.value,
            owners: undefined,
        },
    });
}
</script>

<template>
    <UiTabs v-model="tab" :tabs="tabs">
        <template #panel-general>
            <div class="grid grid-cols-1 gap-gap pt-2 lg:grid-cols-12">
                <div class="lg:col-span-7">
                    <InfoCard v-if="property.latest_record" title="Información vigente" icon="house-door">
                        <UiFormGrid :columns="4">
                        <div class="ui-span-2">
                            <div class="text-caption text-muted">Cédula Catastral</div>
                            <div class="font-medium">{{ property.cadastral_code }}</div>
                        </div>
                        <div class="ui-span-2">
                            <div class="text-caption text-muted">Avalúo</div>
                            <div class="font-medium">{{ formatCurrency(property.latest_record.appraisal_value) }}</div>
                        </div>
                        <div class="ui-span-full">
                            <div class="text-caption text-muted">Dirección</div>
                            <div class="font-medium">{{ property.latest_record.address }}</div>
                        </div>
                        <div class="ui-span-2">
                            <div class="text-caption text-muted">Tipo de predio</div>
                            <div class="font-medium">{{ property.latest_record.property_type?.name ?? '—' }}</div>
                        </div>
                        <div class="ui-span-2">
                            <div class="text-caption text-muted">Destino económico</div>
                            <div class="font-medium">{{ formatRecordEconomicDestination(property.latest_record) }}</div>
                        </div>
                        <div>
                            <div class="text-caption text-muted">Área del terreno</div>
                            <div class="font-medium">{{ formatRecordArea(property.latest_record) }}</div>
                        </div>
                        <div>
                            <div class="text-caption text-muted">Área construida</div>
                            <div class="font-medium">{{ property.latest_record.built_area ? `${formatFloat(property.latest_record.built_area)} m²` : 'N/A' }}</div>
                        </div>
                        </UiFormGrid>
                    </InfoCard>
                    <UiEmpty v-else title="No hay información disponible."></UiEmpty>
                </div>

                <div class="lg:col-span-5">
                    <InfoCard v-if="property.latest_main_owner" title="Propietario principal vigente" icon="user">
                        <UiFormGrid :columns="4">
                        <div class="ui-span-full">
                            <div class="text-caption text-muted">Nombre completo</div>
                            <div class="font-medium">{{ property.latest_main_owner.name }}</div>
                        </div>
                        <div class="ui-span-3">
                            <div class="text-caption text-muted">Documento</div>
                            <div class="font-medium">{{ property.latest_main_owner.identification_type }}
                                {{ property.latest_main_owner.identification_number }}</div>
                        </div>
                        <div>
                            <div class="text-caption text-muted">Orden</div>
                            <div class="font-medium">{{ property.latest_main_owner.order }}</div>
                        </div>
                        </UiFormGrid>
                    </InfoCard>
                    <UiEmpty v-else title="No hay información disponible."></UiEmpty>
                </div>
            </div>
        </template>

        <template #panel-records>
            <div class="flex flex-col gap-gap pt-2">
        <ResourceFilters>
            <FilterField id="filter-record-year" v-model="recordYear" label="Vigencia" type="number" @change="reloadRecords"></FilterField>
        </ResourceFilters>

        <ResourceTable :paginator="records" empty-title="No hay avalúos registrados.">
            <template #headers>
                <th>Vigencia</th>
                <th>Dirección</th>
                <th class="text-right">Avalúo</th>
                <th>Tipo de predio</th>
                <th>Destino económico</th>
                <th class="text-right">Área del terreno</th>
                <th class="text-right">Área construida</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="record in items" :key="record.id">
                    <td class="text-center">{{ record.fiscal_year }}</td>
                    <td>{{ record.address }}</td>
                    <td class="text-right">{{ formatCurrency(record.appraisal_value) }}</td>
                    <td class="text-center">{{ record.property_type?.name }}</td>
                    <td class="text-center">{{ formatRecordEconomicDestination(record) }}</td>
                    <td class="text-right">{{ formatRecordArea(record) }}</td>
                    <td class="text-right">{{ record.built_area ? `${formatFloat(record.built_area)} m²` : 'N/A' }}</td>
                </tr>
            </template>
        </ResourceTable>
            </div>
        </template>

        <template #panel-owners>
            <div class="flex flex-col gap-gap pt-2">
        <ResourceFilters>
            <FilterField id="filter-owner-year" v-model="ownerYear" label="Vigencia" type="number" @change="reloadOwners"></FilterField>
            <FilterField id="filter-owner-order" v-model="ownerOrder" label="Orden" type="number" @change="reloadOwners"></FilterField>
            <FilterField id="filter-owner-name" v-model="ownerName" label="Nombre" type="search" @change="reloadOwners"></FilterField>
            <FilterField id="filter-owner-document" v-model="ownerDocument" label="Documento" type="search" @change="reloadOwners"></FilterField>
        </ResourceFilters>

        <ResourceTable :paginator="owners" empty-title="No hay propietarios registrados.">
            <template #headers>
                <th>Vigencia</th>
                <th>Orden</th>
                <th>Documento</th>
                <th>Nombre completo</th>
                <th>Principal</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="owner in items" :key="owner.id">
                    <td class="text-center">{{ owner.fiscal_year }}</td>
                    <td class="text-center">{{ owner.order }}</td>
                    <td>{{ owner.identification_type }} {{ owner.identification_number }}</td>
                    <td>{{ owner.name }}</td>
                    <InlineToggle
                        permission="treasury.properties.update"
                        v-model="owner.is_main"
                        @update:model-value="router.patch(mainOwnerToggle(owner))"
                    ></InlineToggle>
                </tr>
            </template>
        </ResourceTable>
            </div>
        </template>

        <template v-if="invoices" #panel-invoices>
            <div class="flex flex-col gap-gap pt-2">
        <ResourceTable :paginator="invoices" empty-title="No hay facturas generadas.">
            <template #headers>
                <th>#</th>
                <th>Vigencias</th>
                <th class="text-right">Valor</th>
                <th>Vencimiento</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="invoice in items" :key="invoice.id" :class="{ 'opacity-60': invoice.annulled_at }">
                    <td class="text-center">
                        {{ invoice.consecutive }}
                        <StatusBadge v-if="invoice.kind === 'authorized_invoice'" label="Autorizada" variant="info" class="ml-1"></StatusBadge>
                    </td>
                    <td class="text-center">{{ invoice.years?.join(', ') }}</td>
                    <td class="text-right">{{ formatCurrency(invoice.amount) }}</td>
                    <td class="text-center">{{ formatDate(invoice.due_date) }}</td>
                    <td class="text-center">
                        <StatusBadge
                            :label="invoice.annulled_at ? 'Anulada' : (invoice.paid_at ? 'Pagada' : 'Activa')"
                            :variant="invoice.annulled_at ? 'secondary' : (invoice.paid_at ? 'primary' : 'success')"
                        ></StatusBadge>
                    </td>
                    <td class="ui-table__td text-right">
                        <UiButton size="sm" label="Ver" :href="invoiceUrl(invoice)"></UiButton>
                    </td>
                </tr>
            </template>
        </ResourceTable>
            </div>
        </template>
    </UiTabs>
</template>
