<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { UiBadge, UiButton, UiFormGrid, UiInput, UiPanel } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import { usePermissions } from '@/office/composables/usePermissions';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaSimpleRegimeTransferController';
import { today } from '@/shared/formatting/dates';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

interface TransferRow {
    id: number;
    taxpayer_id: string | null;
    identification: string;
    name: string | null;
    fiscal_year: number;
    period: number | null;
    ica_amount: string;
    signs_amount: string;
    fire_department_amount: string;
    total: string;
    transferred_on: string;
    dian_reference: string;
}

defineProps<{
    transfers: LengthAwarePaginator<TransferRow>;
}>();

const { can } = usePermissions();
const { state } = useTableState({ identification: undefined, fiscal_year: undefined });

const form = useForm({
    identification: '',
    name: '',
    fiscal_year: Number(today().slice(0, 4)),
    period: '' as number | '',
    ica_amount: '',
    signs_amount: '',
    fire_department_amount: '',
    transferred_on: today(),
    dian_reference: '',
});

function submit(): void {
    form.post(store.url(), { preserveScroll: true, onSuccess: () => form.reset() });
}
</script>

<template>
    <Layout title="Transferencias del régimen SIMPLE">
        <p class="text-note text-muted">
            Los contribuyentes del régimen SIMPLE pagan el impuesto consolidado a la DIAN, que transfiere la parte de industria y comercio al municipio.
            Registre aquí cada transferencia con la información que envía la DIAN.
        </p>

        <UiPanel v-if="can('treasury.ica_simple_transfers.manage')">
            <form @submit.prevent="submit">
                <UiFormGrid :columns="4">
                    <UiInput id="identification" v-model="form.identification" label="Identificación" :error="form.errors.identification" required></UiInput>
                    <UiInput id="name" v-model="form.name" label="Nombre"></UiInput>
                    <UiInput id="fiscal_year" v-model.number="form.fiscal_year" type="number" label="Año" required></UiInput>
                    <UiInput id="period" v-model.number="form.period" type="number" min="1" max="12" label="Periodo"></UiInput>
                    <UiInput id="transferred_on" v-model="form.transferred_on" type="date" label="Fecha" required></UiInput>
                    <UiInput id="dian_reference" v-model="form.dian_reference" label="Referencia DIAN" :error="form.errors.dian_reference" required></UiInput>
                    <UiInput id="ica_amount" v-model="form.ica_amount" type="number" min="0" label="Industria y comercio"></UiInput>
                    <UiInput id="signs_amount" v-model="form.signs_amount" type="number" min="0" label="Avisos y tableros"></UiInput>
                    <UiInput id="fire_department_amount" v-model="form.fire_department_amount" type="number" min="0" label="Sobretasa bomberil"></UiInput>
                    <div class="flex items-end">
                        <UiButton type="submit" variant="primary" :disabled="form.processing">Registrar</UiButton>
                    </div>
                </UiFormGrid>
            </form>
        </UiPanel>

        <ResourceFilters>
            <FilterField id="filter-identification" v-model="state.identification" label="Identificación"></FilterField>
            <FilterField id="filter-year" v-model="state.fiscal_year" label="Año gravable"></FilterField>
        </ResourceFilters>

        <ResourceTable :paginator="transfers" empty-title="Sin transferencias registradas.">
            <template #headers>
                <th>Contribuyente</th>
                <th>Año / periodo</th>
                <th>Fecha</th>
                <th>Referencia</th>
                <th class="text-right">ICA</th>
                <th class="text-right">Avisos</th>
                <th class="text-right">Bomberil</th>
                <th class="text-right">Total</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="transfer in items" :key="transfer.id">
                    <td>{{ transfer.identification }} — {{ transfer.name ?? '' }}<UiBadge v-if="!transfer.taxpayer_id" tone="warning" label="Sin inscripción" class="ml-1"></UiBadge></td>
                    <td>{{ transfer.fiscal_year }}<span v-if="transfer.period"> / {{ transfer.period }}</span></td>
                    <td>{{ transfer.transferred_on }}</td>
                    <td>{{ transfer.dian_reference }}</td>
                    <td class="text-right">{{ formatCurrency(transfer.ica_amount) }}</td>
                    <td class="text-right">{{ formatCurrency(transfer.signs_amount) }}</td>
                    <td class="text-right">{{ formatCurrency(transfer.fire_department_amount) }}</td>
                    <td class="text-right">{{ formatCurrency(transfer.total) }}</td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
