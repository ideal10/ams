<script setup lang="ts">
import { computed, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiBadge, UiSearchPage, UiSelect, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import ArchiveSetupNotices from '@/office/components/document-management/ArchiveSetupNotices.vue';
import { shortDate } from '@/office/formatting/archive';
import { ELIMINATION_BADGES } from '@/office/formatting/archiveFiles';
import { index as moduleIndex } from '@/routes/office/document_management';
import { create, index, show } from '@/routes/office/document_management/eliminations';
import type { ArchiveElimination, Paged, SetupNotice } from '@/office/types/documentManagement';

/** The eliminations and the step each one is in, the ones in progress first. */
const props = defineProps<{ eliminations: Paged<ArchiveElimination>; filters: { status: string }; statuses: Record<string, string>; isKeeper: boolean; notices: SetupNotice[] }>();

const COLUMNS: UiColumn[] = [
    { key: 'number', label: 'Eliminación', align: 'center', nowrap: true, fit: true },
    { key: 'reason', label: 'Motivo' },
    { key: 'files_count', label: 'Expedientes', align: 'center', fit: true },
    { key: 'proposed_at', label: 'Propuesta', secondary: 'proposed_by' },
    { key: 'published_until', label: 'Publicada hasta', align: 'center', nowrap: true, fit: true, format: (value: string) => shortDate(value) },
    { key: 'record_number', label: 'Acta', align: 'center', fit: true, secondary: 'record_day' },
    { key: 'status', label: 'Estado', align: 'center', fit: true },
];

const form = reactive({ ...props.filters });

function search(page = 1) {
    router.get(index().url, Object.fromEntries(Object.entries({ ...form, page: page > 1 ? String(page) : '' }).filter(([, value]) => value !== '')), { preserveState: true, replace: true });
}

const statusOptions = computed(() => [{ value: '', label: 'Todas' }, ...Object.entries(props.statuses).map(([value, label]) => ({ value, label }))]);
const rows = computed(() => props.eliminations.rows.map((elimination) => ({ ...elimination, record_day: shortDate(elimination.record_date) })));

const open = (elimination: ArchiveElimination) => router.visit(show(elimination.number).url);
</script>

<template>
    <DocumentManagement title="Disposición final" :create-href="isKeeper ? create().url : undefined" create-route="office.document_management.eliminations.create" :back-href="moduleIndex().url">
        <UiSearchPage
            :results-title="`Resultados: ${eliminations.total}`" :columns="COLUMNS" :rows="rows" empty="No hay eliminaciones." :page="eliminations.page" :pages="eliminations.pages"
            @search="search()" @clear="form.status = ''; search()" @open="open" @page="search"
        >
            <template #note>
                <ArchiveSetupNotices :notices="notices"></ArchiveSetupNotices>
                <p class="text-note text-muted">Abra una eliminación con doble clic. Lo que se conserva para siempre va por una transferencia secundaria.</p>
            </template>
            <template #filters>
                <UiSelect id="elimination-status" v-model="form.status" label="Estado" :options="statusOptions" @change="search()"></UiSelect>
            </template>
            <template #cell-status="{ row }">
                <UiBadge :tone="ELIMINATION_BADGES[row.status as keyof typeof ELIMINATION_BADGES]" :label="row.status_label"></UiBadge>
            </template>
        </UiSearchPage>
    </DocumentManagement>
</template>
