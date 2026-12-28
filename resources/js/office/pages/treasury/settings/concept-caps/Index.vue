<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiBadge, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ActionButton from '@/office/components/actions/ActionButton.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import { create, edit, destroy } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptCapController';
import { formatFloat } from '@/office/formatting';
import type { PropertyTaxConceptCap } from '@/office/types/treasury/settings/PropertyTaxConceptCap';

type ConceptCapWithCount = PropertyTaxConceptCap & { concepts_count: number };

const props = defineProps<{
    conceptCaps: ConceptCapWithCount[];
    typeLabels: Record<string, string>;
}>();

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'id', label: 'Id', align: 'center', fit: true },
    { key: 'type', label: 'Tipo', format: (value) => props.typeLabels[value] ?? value },
    { key: 'percentage', label: 'Porcentaje', align: 'right', format: (_, row) => `${formatFloat(row.values[0] ?? 0)}%` },
    { key: 'priority', label: 'Prioridad', align: 'center' },
    { key: 'concepts_count', label: 'Tarifas', align: 'center' },
    { key: 'actions', label: 'Acciones', fit: true },
];

function openCap(cap: ConceptCapWithCount): void {
    if (can('treasury.concept_caps.manage')) {
        router.get(edit(cap));
    }
}
</script>

<template>
    <Layout title="Topes de Tarifa">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.concept_caps.manage')" @create="router.get(create())"></ActionButtons>
        </template>

        <UiTable
            fill
            openable
            :columns="columns"
            :rows="conceptCaps"
            empty="No hay topes de tarifa. Crea un tope para limitar el resultado de una tarifa."
            @open="openCap"
        >
            <template #cell-concepts_count="{ value }">
                <UiBadge :label="value"></UiBadge>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex items-center gap-1">
                    <ActionButton v-if="can('treasury.concept_caps.manage')" label="Editar" @click="router.get(edit(row))"></ActionButton>
                    <ConfirmAction
                        permission="treasury.concept_caps.manage"
                        label="Eliminar"
                        message="¿Eliminar este tope?"
                        @confirm="router.delete(destroy(row))"
                    ></ConfirmAction>
                </div>
            </template>
        </UiTable>
    </Layout>
</template>
