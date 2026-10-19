<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import RowActions from '@/private/components/tables/RowActions.vue';
import ActiveToggle from '@/private/components/status/ActiveToggle.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import { create, edit, destroy, activeToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ConceptController';
import { formatFloat } from '@/private/formatting';
import { buildRatePeriodDetail, rateSettingTypeLabels } from '@/private/formatting/propertyTaxModifiers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxConcept } from '@/private/types/treasury/settings/PropertyTaxConcept';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';

defineProps<{
    concepts: LengthAwarePaginator<PropertyTaxConcept & { statute?: PropertyTaxStatute }>;
    statutes: Pick<PropertyTaxStatute, 'id' | 'name'>[];
}>();

const { state } = useTableState({ year: undefined, statute_id: undefined });

const { can } = usePermissions();
</script>

<template>
    <Layout title="Tarifas Prediales">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.concepts.manage')" disable-go-back @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-year" v-model="state.year" label="Año" type="number"></FilterField>
            <div class="col-12 col-sm-auto">
                <label class="form-label form-label-sm mb-1" for="filter-statute">Estatuto</label>
                <select id="filter-statute" class="form-select form-select-sm" v-model="state.statute_id">
                    <option :value="undefined">Todos</option>
                    <option v-for="statute in statutes" :key="statute.id" :value="statute.id">{{ statute.name }}</option>
                </select>
            </div>
        </ResourceFilters>

        <ResourceTable
            :paginator="concepts"
            empty-title="No hay tarifas para los filtros actuales."
            empty-message="Ajusta los filtros o crea una nueva tarifa."
        >
            <template #headers>
                <th>Id</th>
                <th>Tipo</th>
                <th class="text-end">Valor</th>
                <th class="text-end">Divisor</th>
                <th>Tarifas</th>
                <th>Vigencia (opcional)</th>
                <th>Estatuto</th>
                <th>Acciones</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="concept in items" :key="concept.id">
                    <td class="text-center">{{ concept.id }}</td>
                    <td>{{ rateSettingTypeLabels[concept.type] ?? concept.type }}</td>
                    <td class="text-end">{{ formatFloat(concept.rates?.[0]?.value ?? 0) }}</td>
                    <td class="text-end">{{ concept.rates?.[0]?.divisor ?? '—' }}</td>
                    <td class="text-center small">{{ concept.rates?.length ?? 0 }}</td>
                    <td class="text-center small text-muted">
                        {{ concept.rates?.[0] ? buildRatePeriodDetail(concept.rates[0]) : '—' }}
                    </td>
                    <td>{{ concept.statute?.name ?? '—' }}</td>
                    <RowActions
                        permission="treasury.concepts.manage"
                        @edit="router.get(edit(concept))"
                        show-delete
                        delete-label="Eliminar"
                        @delete="router.delete(destroy(concept))"
                    ></RowActions>
                    <ActiveToggle
                        permission="treasury.concepts.manage"
                        v-model="concept.is_active"
                        @update:model-value="router.patch(activeToggle(concept))"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
