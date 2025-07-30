<script setup lang="ts">
import { inject, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import Table from '@/shared/Components/SimpleTable.vue';
import PaginatorLinks from '@/shared/Components/Pagination/LengthAwarePaginatorLinks.vue';
import type { Property } from '@/organization/Types/Treasury/Property';
import type { PropertyRecord } from '@/organization/Types/Treasury/PropertyRecord';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';
import type { Print } from '@/shared/format_plugin';
import InlineToggle from '@/organization/Components/InlineToggle.vue';

const routePrefix = 'org.treasury.properties';
const routePrefixStatementsNested = routePrefix + '.account_statements';

defineProps<{
    property: Property,
    records: LengthAwarePaginator<PropertyRecord>,
    owners: LengthAwarePaginator<any>
}>();

const $print = inject<Print>('$print');

function printRecordEconomicDestination(record: PropertyRecord) {
    return `${record.economic_destination_code?.economic_destination?.name ?? 'Sin asignar'} (${record.economic_destination_code?.code})`;
}

function printRecordArea(record: PropertyRecord) {
    return `${$print?.numbers.unit(record.hectares, 'hectare')} - ${$print?.numbers.float(record.square_meters)} m²`;
}

const filters = ref({
    record_year: route().queryParams.record_year || null,
    owner_year: route().queryParams.owner_year || null,
    owner_order: route().queryParams.owner_order || null,
    owner_name: route().queryParams.owner_name || null,
    owner_document: route().queryParams.owner_document || null
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, records: null, owners: null } });
}, { deep: true });
</script>

<template>
    <Layout :title="`Ver Predio (ID: ${property.id})`">
        <template #actions>
            <ActionButtons enable-search
                @search="router.get(route(routePrefix + '.index'))"
            >
                <button class="btn btn-action" @click="router.get(route(routePrefixStatementsNested + '.create', property.id))">
                    <span>Crear Estado de Cuenta</span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M440-440H200v-80h240v-240h80v240h240v80H520v240h-80v-240Z"></path></svg>
                </button>
            </ActionButtons>
        </template>

        <div class="mb-3 px-3 row">
            <div class="col">
                <label class="col-form-label" for="registration_number">Matricula Inmobiliaria</label>
                <input class="form-control" type="text" id="registration_number" disabled readonly
                    :value="property.registration_number ?? 'N/A'">
            </div>

            <div class="col">
                <label class="col-form-label" for="cadastral_code">Código catastral</label>
                <input class="form-control" type="text" id="cadastral_code" disabled readonly
                    :value="property.cadastral_code">
            </div>
        </div>

        <h3 class="org-title-sm">Información vigente</h3>

        <div v-if="property.latest_record" class="mb-3 px-3">
            <div class="row">
                <div class="col">
                    <label class="col-form-label">Dirección</label>
                    <input class="form-control text-center" type="text" disabled readonly
                        :value="property.latest_record.address">
                </div>

                <div class="col">
                    <label class="col-form-label">Avaluo</label>
                    <input class="form-control text-center" type="text" disabled readonly
                        :value="$print.numbers.currency(property.latest_record.appraisal_value)">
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
                        :value="printRecordEconomicDestination(property.latest_record)">
                </div>

                <div class="col">
                    <label class="col-form-label">Área del terreno</label>
                    <input class="form-control text-center" type="text" disabled readonly
                        :value="printRecordArea(property.latest_record)">
                </div>

                <div class="col">
                    <label class="col-form-label">Área construida</label>
                    <input class="form-control text-center" type="text" disabled readonly
                        :value="$print.numbers.float(property.latest_record.built_area) + ' m²'">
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
                <input class="form-control text-center" type="text" disabled readonly
                    :value="1">
            </div>

            <div class="col">
                <label class="col-form-label">Nombre completo</label>
                <input class="form-control text-center" type="text" disabled readonly
                    :value="property.latest_main_owner.name">
            </div>

            <div class="col-3">
                <label class="col-form-label">Documento</label>
                <input class="form-control text-center" type="text" disabled readonly
                    :value="`${property.latest_main_owner.document_type} ${property.latest_main_owner.document_number}`">
            </div>
        </div>
        <div v-else class="mb-3 px-3">No hay información disponible.</div>

        <h3 class="org-title-sm">Histórico de información</h3>

        <div id="filter-records" class="m-3 row">
            <div class="col-1">
                <label class="col-form-label-sm" for="filter-year">Vigencia</label>
                <input class="form-control form-control-sm" type="number" id="filter-year" v-model="filters.record_year">
            </div>
        </div>

        <Table :headers="['Id', 'Vigencia', 'Direccion', 'Avaluo', 'Tipo de predio', 'Destino económico', 'Área del terreno', 'Área construida']">
            <template #rows>
                <tr v-for="record in records.data" :key="record.id">
                    <td class="text-center">{{ record.id }}</td>
                    <td class="text-center">{{ record.fiscal_year }}</td>
                    <td>{{ record.address }}</td>
                    <td class="text-end">{{ $print.numbers.currency(record.appraisal_value) }}</td>
                    <td class="text-center">{{ record.property_type?.name }}</td>
                    <td class="text-center">{{ printRecordEconomicDestination(record) }}</td>
                    <td class="text-end">{{ printRecordArea(record) }}</td>
                    <td class="text-end">{{ record.built_area ? `${$print.numbers.float(record.built_area)} m²` : 'N/A' }}</td>
                </tr>
            </template>
        </Table>
        <PaginatorLinks :paginator="records"></PaginatorLinks>

        <h3 class="org-title-sm">Histórico de propietarios</h3>

        <div id="filter-owners" class="m-3 row">
            <div class="col-1">
                <label class="col-form-label-sm" for="filter-year">Vigencia</label>
                <input class="form-control form-control-sm" type="number" id="filter-year" v-model="filters.owner_year">
            </div>

            <div class="col-1">
                <label class="col-form-label-sm" for="filter-month">Orden</label>
                <input class="form-control form-control-sm" type="number" id="filter-month" v-model="filters.owner_order">
            </div>

            <div class="col">
                <label class="col-form-label-sm" for="filter-month">Nombre</label>
                <input class="form-control form-control-sm" type="text" id="filter-month" v-model="filters.owner_name">
            </div>

            <div class="col-3">
                <label class="col-form-label-sm" for="filter-month">Documento</label>
                <input class="form-control form-control-sm" type="text" id="filter-month" v-model="filters.owner_document">
            </div>
        </div>

        <Table :headers="['Id', 'Vigencia', 'Orden', 'Documento', 'Nombre completo', 'Principal']">
            <template #rows>
                <tr v-for="owner in owners.data" :key="owner.id">
                    <td class="text-center">{{ owner.id }}</td>
                    <td class="text-center">{{ owner.fiscal_year }}</td>
                    <td class="text-center">{{ owner.order }}</td>
                    <td>{{ owner.document_type }} {{ owner.document_number }}</td>
                    <td>{{ owner.name }}</td>
                    <InlineToggle
                        v-model="owner.is_main"
                        @update:model-value="router.patch(route(routePrefix + '.main_toggle', owner.id))"
                    ></InlineToggle>
                </tr>
            </template>
        </Table>
        <PaginatorLinks :paginator="owners"></PaginatorLinks>
    </Layout>
</template>
