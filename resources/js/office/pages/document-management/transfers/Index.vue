<script setup lang="ts">
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiFilters, UiPagination, UiSelect, UiTable, type UiColumn, type UiTone } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { index as moduleIndex } from '@/routes/office/document_management';
import { create, index, show } from '@/routes/office/document_management/transfers';
import type { ArchiveTransfer, Paged, SetupNotice, TransferStatus } from '@/office/types/documentManagement';

/** The transfers sent and received, the ones to receive first. */
const props = defineProps<{ transfers: Paged<ArchiveTransfer>; filters: { status: string; kind: string }; options: { statuses: Record<string, string>; kinds: Record<string, string> }; notices: SetupNotice[] }>();

const TONES: Record<TransferStatus, UiTone> = { sent: 'warning', received: 'success', annulled: 'danger' };

const COLUMNS: UiColumn[] = [
    { key: 'number', label: 'Transferencia', align: 'center', nowrap: true },
    { key: 'kind_label', label: 'Tipo' },
    { key: 'dependency_name', label: 'Dependencia' },
    { key: 'items_count', label: 'Expedientes', align: 'center' },
    { key: 'sent_at', label: 'Enviada', secondary: 'sent_by' },
    { key: 'finished_at', label: 'Recibida' },
    { key: 'status_label', label: 'Estado', align: 'center' },
];

const form = reactive({ ...props.filters });

function search(page = 1) {
    router.get(index().url, Object.fromEntries(Object.entries({ ...form, page: page > 1 ? String(page) : '' }).filter(([, value]) => value !== '')), { preserveState: true, replace: true });
}

function clear() {
    Object.assign(form, { status: '', kind: '' });
    search();
}

function choose(field: 'status' | 'kind', value: string | number | boolean) {
    form[field] = String(value);
    search();
}

const open = (transfer: ArchiveTransfer) => router.visit(show(transfer.number).url);
</script>

<template>
    <DocumentManagement title="Transferencias" :create-href="create().url" create-route="office.document_management.transfers.create" :back-href="moduleIndex().url">
        <UiAlert v-for="notice in notices" :key="notice.key" :tone="notice.is_required ? 'warning' : 'info'">
            <span class="flex flex-wrap items-center justify-between gap-gap">
                <span>{{ notice.message }}<template v-if="!notice.url"> Pídaselo al encargado del archivo.</template></span>
                <UiButton v-if="notice.url" :variant="notice.is_required ? 'primary' : 'outline'" size="sm" :href="notice.url" :label="notice.button"></UiButton>
            </span>
        </UiAlert>

        <UiFilters :buttons="false">
            <UiSelect id="transfer-status" label="Estado" :model-value="form.status" :options="[{ value: '', label: 'Todas' }, ...Object.entries(options.statuses).map(([value, label]) => ({ value, label }))]" @update:model-value="choose('status', $event)"></UiSelect>
            <UiSelect id="transfer-kind" label="Tipo" :model-value="form.kind" :options="[{ value: '', label: 'Todas' }, ...Object.entries(options.kinds).map(([value, label]) => ({ value, label }))]" @update:model-value="choose('kind', $event)"></UiSelect>
        </UiFilters>

        <h2 class="text-note font-semibold text-copy">Resultados: {{ transfers.total }}</h2>
        <UiAlert tone="info">Abra una transferencia con doble clic. Las que están por recibir salen primero.</UiAlert>
        <UiTable fill openable :columns="COLUMNS" :rows="transfers.rows" empty="No hay transferencias." @open="open">
            <template #cell-items_count="{ row }">{{ row.status === 'received' ? `${row.accepted_count} de ${row.items_count}` : row.items_count }}</template>
            <template #cell-finished_at="{ row }"><template v-if="row.status === 'received'">{{ row.finished_at }}<span class="ui-secondary">{{ row.finished_by }}</span></template></template>
            <template #cell-status_label="{ row }"><UiBadge :tone="TONES[row.status as TransferStatus]" :label="row.status_label"></UiBadge></template>
        </UiTable>
        <UiPagination v-if="transfers.pages > 1" :page="transfers.page" :pages="transfers.pages" @change="search"></UiPagination>
    </DocumentManagement>
</template>
