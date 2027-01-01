<script setup lang="ts">
import { UiButton, UiSelect } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import { usePermissions } from '@/office/composables/usePermissions';
import { create, show } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaDeclarationController';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { IcaDeclarationRow, IcaOption } from '@/office/types/treasury/IcaTax';

defineProps<{
    declarations: LengthAwarePaginator<IcaDeclarationRow>;
    statuses: IcaOption[];
}>();

const { can } = usePermissions();
const { state } = useTableState({ identification: undefined, fiscal_year: undefined, status: undefined });
</script>

<template>
    <Layout title="Declaraciones de industria y comercio">
        <template #actions>
            <ActionButtons>
                <ActionBarLink v-if="can('treasury.ica_declarations.create')" label="Nueva declaración" icon="add" :href="create().url"></ActionBarLink>
            </ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-identification" v-model="state.identification" label="Identificación"></FilterField>
            <FilterField id="filter-year" v-model="state.fiscal_year" label="Año gravable"></FilterField>
            <UiSelect
                id="filter-status"
                label="Estado"
                :model-value="state.status ?? ''"
                :options="statuses"
                placeholder="Todos"
                class="w-full sm:w-56"
                @update:model-value="state.status = $event === '' ? undefined : String($event)"
            ></UiSelect>
        </ResourceFilters>

        <ResourceTable :paginator="declarations" empty-title="Sin declaraciones.">
            <template #headers>
                <th>Número</th>
                <th>Contribuyente</th>
                <th>Formulario</th>
                <th>Año / periodo</th>
                <th>Estado</th>
                <th class="text-right">Total a pagar</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="declaration in items" :key="declaration.id">
                    <td>{{ declaration.number ?? '—' }} <span class="text-muted text-note">v{{ declaration.version }}</span></td>
                    <td>{{ declaration.taxpayer_identification }} — {{ declaration.taxpayer_name }}</td>
                    <td>{{ declaration.form_type }}</td>
                    <td>{{ declaration.fiscal_year }}<span v-if="declaration.period"> / {{ declaration.period }}</span></td>
                    <td>{{ declaration.status_label }}</td>
                    <td class="text-right">{{ formatCurrency(declaration.total_payable) }}</td>
                    <td class="text-right">
                        <UiButton size="sm" :href="show(declaration.id).url">Ver</UiButton>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
