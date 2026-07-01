<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import InlineToggle from '@/private/components/status/InlineToggle.vue';
import { mainOwnerToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import {
    formatCurrency,
    formatFloat,
    formatRecordEconomicDestination,
    formatRecordArea,
} from '@/private/formatting';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/private/types/treasury/PropertyOwner';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

defineProps<{
    property: Property;
    records: LengthAwarePaginator<PropertyRecord>;
    owners: LengthAwarePaginator<PropertyOwner>;
}>();

const tab = ref<'general' | 'records' | 'owners'>('general');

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
    <div class="mb-3 px-3 row">
        <div class="col">
            <label class="col-form-label" for="registration_number">Matrícula Inmobiliaria</label>
            <input class="form-control" type="text" id="registration_number" disabled readonly
                :value="property.registration_number ?? 'N/A'">
        </div>

        <div class="col">
            <label class="col-form-label" for="cadastral_code">Cédula Catastral</label>
            <input class="form-control" type="text" id="cadastral_code" disabled readonly
                :value="property.cadastral_code">
        </div>
    </div>

    <ul class="nav nav-tabs">
        <li class="nav-item">
            <button class="nav-link" :class="{ active: tab === 'general' }" @click="tab = 'general'">
                General
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" :class="{ active: tab === 'records' }" @click="tab = 'records'">
                Avalúos
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" :class="{ active: tab === 'owners' }" @click="tab = 'owners'">
                Propietarios
            </button>
        </li>
    </ul>

    <template v-if="tab === 'general'">
        <h3 class="org-title-sm">Información vigente</h3>

        <div v-if="property.latest_record" class="mb-3 px-3">
            <div class="row">
                <div class="col">
                    <label class="col-form-label">Dirección</label>
                    <input class="form-control text-center" type="text" disabled readonly
                        :value="property.latest_record.address">
                </div>
                <div class="col">
                    <label class="col-form-label">Avalúo</label>
                    <input class="form-control text-center" type="text" disabled readonly
                        :value="formatCurrency(property.latest_record.appraisal_value)">
                </div>
            </div>

            <div class="row">
                <div class="col">
                    <label class="col-form-label">Tipo de predio</label>
                    <input class="form-control text-center" type="text" disabled readonly
                        :value="property.latest_record?.property_type?.name">
                </div>
                <div class="col">
                    <label class="col-form-label">Destino económico</label>
                    <input class="form-control text-center" type="text" disabled readonly
                        :value="formatRecordEconomicDestination(property.latest_record)">
                </div>
                <div class="col">
                    <label class="col-form-label">Área del terreno</label>
                    <input class="form-control text-center" type="text" disabled readonly
                        :value="formatRecordArea(property.latest_record)">
                </div>
                <div class="col">
                    <label class="col-form-label">Área construida</label>
                    <input class="form-control text-center" type="text" disabled readonly
                        :value="`${formatFloat(property.latest_record.built_area)} m²`">
                </div>
            </div>
        </div>
        <div v-else class="mb-3 px-3">No hay información disponible.</div>

        <h3 class="org-title-sm">Propietario principal vigente:</h3>

        <div v-if="property.latest_main_owner" class="mb-3 px-3 row">
            <div class="col-1">
                <label class="col-form-label">Orden</label>
                <input class="form-control text-center" type="text" disabled readonly
                    :value="property.latest_main_owner.order">
            </div>
            <div class="col-1">
                <label class="col-form-label">Total</label>
                <input class="form-control text-center" type="text" disabled readonly :value="1">
            </div>
            <div class="col">
                <label class="col-form-label">Nombre completo</label>
                <input class="form-control text-center" type="text" disabled readonly
                    :value="property.latest_main_owner.name">
            </div>
            <div class="col-3">
                <label class="col-form-label">Documento</label>
                <input class="form-control text-center" type="text" disabled readonly
                    :value="`${property.latest_main_owner.identification_type} ${property.latest_main_owner.identification_number}`">
            </div>
        </div>
        <div v-else class="mb-3 px-3">No hay información disponible.</div>
    </template>

    <template v-if="tab === 'records'">
        <h3 class="org-title-sm">Histórico de información</h3>

        <ResourceFilters>
            <FilterField id="filter-record-year" v-model="recordYear" label="Vigencia" type="number" @change="reloadRecords"></FilterField>
        </ResourceFilters>

        <ResourceTable :paginator="records" empty-title="No hay avalúos registrados.">
            <template #headers>
                <th>Id</th>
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
                    <td class="text-center">{{ record.id }}</td>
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
        <h3 class="org-title-sm">Histórico de propietarios</h3>

        <ResourceFilters>
            <FilterField id="filter-owner-year" v-model="ownerYear" label="Vigencia" type="number" @change="reloadOwners"></FilterField>
            <FilterField id="filter-owner-order" v-model="ownerOrder" label="Orden" type="number" @change="reloadOwners"></FilterField>
            <FilterField id="filter-owner-name" v-model="ownerName" label="Nombre" type="search" @change="reloadOwners"></FilterField>
            <FilterField id="filter-owner-document" v-model="ownerDocument" label="Documento" type="search" @change="reloadOwners"></FilterField>
        </ResourceFilters>

        <ResourceTable :paginator="owners" empty-title="No hay propietarios registrados.">
            <template #headers>
                <th>Id</th>
                <th>Vigencia</th>
                <th>Orden</th>
                <th>Documento</th>
                <th>Nombre completo</th>
                <th>Principal</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="owner in items" :key="owner.id">
                    <td class="text-center">{{ owner.id }}</td>
                    <td class="text-center">{{ owner.fiscal_year }}</td>
                    <td class="text-center">{{ owner.order }}</td>
                    <td>{{ owner.identification_type }} {{ owner.identification_number }}</td>
                    <td>{{ owner.name }}</td>
                    <InlineToggle
                        v-model="owner.is_main"
                        @update:model-value="router.patch(mainOwnerToggle(owner).url)"
                    ></InlineToggle>
                </tr>
            </template>
        </ResourceTable>
    </template>
</template>
