<script setup lang="ts">
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import InlineToggle from '@/private/components/status/InlineToggle.vue';
import InfoCard from '@/private/components/layout/InfoCard.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { mainOwnerToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import { show as showInvoice } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import { show as showAuthorizedInvoice } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';
import {
    formatCurrency,
    formatFloat,
    formatDate,
    formatRecordEconomicDestination,
    formatRecordArea,
} from '@/private/formatting';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/private/types/treasury/PropertyOwner';
import type { PropertyTaxInvoice } from '@/private/types/treasury/PropertyTaxInvoice';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

const { property } = defineProps<{
    property: Property;
    records: LengthAwarePaginator<PropertyRecord>;
    owners: LengthAwarePaginator<PropertyOwner>;
    invoices: LengthAwarePaginator<PropertyTaxInvoice>;
}>();

const tab = ref<'general' | 'records' | 'owners' | 'invoices'>('general');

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
    router.reload({ data: { record_year: recordYear.value, records: undefined }, preserveScroll: true });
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
        preserveScroll: true,
    });
}
</script>

<template>
    <ul class="nav nav-tabs-priv mb-4">
        <li class="nav-item">
            <button class="nav-link" :class="{ active: tab === 'general' }" @click="tab = 'general'">
                General
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" :class="{ active: tab === 'records' }" @click="tab = 'records'">
                Histórico Predial
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" :class="{ active: tab === 'owners' }" @click="tab = 'owners'">
                Histórico de Propietarios
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" :class="{ active: tab === 'invoices' }" @click="tab = 'invoices'">
                Facturas
            </button>
        </li>
    </ul>

    <template v-if="tab === 'general'">
        <div class="row">
            <div class="col-lg-7">
                <InfoCard v-if="property.latest_record" title="Información vigente" icon="house-door">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="field-label mb-1">Cédula Catastral</label>
                            <div class="fw-medium">{{ property.cadastral_code }}</div>
                        </div>
                        <div class="col-md-6">
                            <label class="field-label mb-1">Avalúo</label>
                            <div class="fw-medium"><span class="text-accent-priv">{{ formatCurrency(property.latest_record.appraisal_value) }}</span></div>
                        </div>
                        <div class="col-md-12">
                            <label class="field-label mb-1">Dirección</label>
                            <div class="fw-medium">{{ property.latest_record.address }}</div>
                        </div>
                        <div class="col-md-6">
                            <label class="field-label mb-1">Tipo de predio</label>
                            <div class="fw-medium">{{ property.latest_record.property_type?.name ?? '—' }}</div>
                        </div>
                        <div class="col-md-6">
                            <label class="field-label mb-1">Destino económico</label>
                            <div class="fw-medium">{{ formatRecordEconomicDestination(property.latest_record) }}</div>
                        </div>
                        <div class="col-md-3">
                            <label class="field-label mb-1">Área del terreno</label>
                            <div class="fw-medium">{{ formatRecordArea(property.latest_record) }}</div>
                        </div>
                        <div class="col-md-3">
                            <label class="field-label mb-1">Área construida</label>
                            <div class="fw-medium">{{ property.latest_record.built_area ? `${formatFloat(property.latest_record.built_area)} m²` : 'N/A' }}</div>
                        </div>
                    </div>
                </InfoCard>
                <div v-else class="card-pub text-muted-priv">No hay información disponible.</div>
            </div>

            <div class="col-lg-5">
                <InfoCard v-if="property.latest_main_owner" title="Propietario principal vigente" icon="person-vcard">
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="field-label mb-1">Nombre completo</label>
                            <div class="fw-medium">{{ property.latest_main_owner.name }}</div>
                        </div>
                        <div class="col-md-8">
                            <label class="field-label mb-1">Documento</label>
                            <div class="fw-medium">
                                {{ property.latest_main_owner.identification_type }}
                                {{ property.latest_main_owner.identification_number }}
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="field-label mb-1">Orden</label>
                            <div class="fw-medium">{{ property.latest_main_owner.order }}</div>
                        </div>
                    </div>
                </InfoCard>
                <div v-else class="card-pub text-muted-priv">No hay información disponible.</div>
            </div>
        </div>
    </template>

    <template v-if="tab === 'records'">
        <ResourceFilters>
            <FilterField id="filter-record-year" v-model="recordYear" label="Vigencia" type="number" @change="reloadRecords"></FilterField>
        </ResourceFilters>

        <ResourceTable :paginator="records" empty-title="No hay avalúos registrados.">
            <template #headers>
                <th>Vigencia</th>
                <th>Dirección</th>
                <th class="text-end">Avalúo</th>
                <th>Tipo de predio</th>
                <th>Destino económico</th>
                <th class="text-end">Área del terreno</th>
                <th class="text-end">Área construida</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="record in items" :key="record.id">
                    <td class="text-center">{{ record.fiscal_year }}</td>
                    <td>{{ record.address }}</td>
                    <td class="text-end">{{ formatCurrency(record.appraisal_value) }}</td>
                    <td class="text-center">{{ record.property_type?.name }}</td>
                    <td class="text-center">{{ formatRecordEconomicDestination(record) }}</td>
                    <td class="text-end">{{ formatRecordArea(record) }}</td>
                    <td class="text-end">{{ record.built_area ? `${formatFloat(record.built_area)} m²` : 'N/A' }}</td>
                </tr>
            </template>
        </ResourceTable>
    </template>

    <template v-if="tab === 'owners'">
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
    </template>

    <template v-if="tab === 'invoices'">
        <ResourceTable :paginator="invoices" empty-title="No hay facturas generadas.">
            <template #headers>
                <th>#</th>
                <th>Vigencias</th>
                <th class="text-end">Valor</th>
                <th>Vencimiento</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="invoice in items" :key="invoice.id" :class="{ 'table-secondary': invoice.deleted_at }">
                    <td class="text-center">
                        {{ invoice.consecutive }}
                        <StatusBadge v-if="invoice.kind === 'authorized_invoice'" label="Autorizada" variant="info" class="ms-1"></StatusBadge>
                    </td>
                    <td class="text-center">{{ invoice.years?.join(', ') }}</td>
                    <td class="text-end">{{ formatCurrency(invoice.amount) }}</td>
                    <td class="text-center">{{ formatDate(invoice.due_date) }}</td>
                    <td class="text-center">
                        <StatusBadge
                            :label="invoice.deleted_at ? 'Anulada' : (invoice.paid_at ? 'Pagada' : 'Activa')"
                            :variant="invoice.deleted_at ? 'secondary' : (invoice.paid_at ? 'primary' : 'success')"
                        ></StatusBadge>
                    </td>
                    <td class="text-end">
                        <Link :href="invoiceUrl(invoice)" class="btn btn-sm btn-outline-secondary">
                            Ver
                        </Link>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </template>
</template>
