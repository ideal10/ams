<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/IcaTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import RowActions from '@/private/components/tables/RowActions.vue';
import ActiveToggle from '@/private/components/status/ActiveToggle.vue';
import { create, edit, activeToggle } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/SanctionController';
import { formatFloat } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { ICATaxSanction } from '@/private/types/treasury/settings/ICATaxSanction';

defineProps<{ sanctions: LengthAwarePaginator<ICATaxSanction> }>();
</script>

<template>
    <Layout title="Sanciones ICA">
        <template #actions>
            <ActionButtons enable-create @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="sanctions"
            empty-title="No hay sanciones registradas."
            empty-message="Crea una sanción para aplicarla en las declaraciones."
        >
            <template #headers>
                <th>Id</th>
                <th>Nombre</th>
                <th class="text-end">Tarifa</th>
                <th>Código legado</th>
                <th>Acciones</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="sanction in items" :key="sanction.id">
                    <td class="text-center">{{ sanction.id }}</td>
                    <td>{{ sanction.name }}</td>
                    <td class="text-end">{{ formatFloat(sanction.rate) }}</td>
                    <td class="text-center">{{ sanction.legacy_sanction_id ?? '—' }}</td>
                    <RowActions @edit="router.get(edit(sanction))"></RowActions>
                    <ActiveToggle
                        v-model="sanction.is_active"
                        @update:model-value="router.patch(activeToggle(sanction))"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
