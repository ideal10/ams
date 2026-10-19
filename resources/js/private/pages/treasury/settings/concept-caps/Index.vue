<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ConfirmAction from '@/private/components/actions/ConfirmAction.vue';
import { create, edit, destroy } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ConceptCapController';
import { formatFloat } from '@/private/formatting';
import type { PropertyTaxConceptCap } from '@/private/types/treasury/settings/PropertyTaxConceptCap';

type ConceptCapWithCount = PropertyTaxConceptCap & { concepts_count: number };

defineProps<{
    conceptCaps: ConceptCapWithCount[];
    typeLabels: Record<string, string>;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Topes de Tarifa">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.concept_caps.manage')" disable-go-back @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceTable
            :items="conceptCaps"
            empty-title="No hay topes de tarifa."
            empty-message="Crea un tope para limitar el resultado de una tarifa."
        >
            <template #headers>
                <th>Id</th>
                <th>Tipo</th>
                <th class="text-end">Porcentaje</th>
                <th class="text-center">Prioridad</th>
                <th class="text-center">Tarifas</th>
                <th>Acciones</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="cap in items" :key="cap.id">
                    <td class="text-center">{{ cap.id }}</td>
                    <td>{{ typeLabels[cap.type] ?? cap.type }}</td>
                    <td class="text-end">{{ formatFloat(cap.values[0] ?? 0) }}%</td>
                    <td class="text-center">{{ cap.priority }}</td>
                    <td class="text-center">
                        <span class="badge bg-secondary">{{ cap.concepts_count }}</span>
                    </td>
                    <td>
                        <div class="d-flex align-items-center gap-1">
                            <button v-if="can('treasury.concept_caps.manage')" type="button" class="btn btn-sm btn-outline-secondary" @click="router.get(edit(cap))">
                                Editar
                            </button>
                            <ConfirmAction
                                permission="treasury.concept_caps.manage"
                                label="Eliminar"
                                message="¿Eliminar este tope?"
                                @confirm="router.delete(destroy(cap))"
                            ></ConfirmAction>
                        </div>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
