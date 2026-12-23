<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiBadge, UiButton, UiAlert, UiInput, UiModal, UiSearchPage, UiSelect, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import IaTeamPicker from '@/office/components/internal-audit/IaTeamPicker.vue';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { usePermissions } from '@/office/composables/usePermissions';
import { shortDate } from '@/office/formatting/archive';
import { recordOptions } from '@/office/formatting/internalAudit';
import { index as moduleIndex } from '@/routes/office/mipg';
import { index, show, store } from '@/routes/office/mipg/internal_audit/audits';
import { AUDIT_BADGES, type AuditRow, type Auditor } from '@/office/types/internalAudit';
import type { Paged } from '@/office/types/documentManagement';

/** The audits. A new one is opened from an activity of an approved plan. */
const props = defineProps<{
    audits: Paged<AuditRow>;
    filters: { search: string; status: string; year: string; mine: string };
    statuses: Record<string, string>;
    years: number[];
    plannable: { id: string; year: number; name: string; unit_name: string; owner_name: string; starts_on: string; ends_on: string }[];
    auditors: Auditor[];
}>();

const { can } = usePermissions();
const { busy, send } = useArchiveRequest();
const form = reactive({ ...props.filters });
const isOpen = ref(false);
const activity = ref('');
const team = ref<string[]>([]);

function search(page = 1) {
    router.get(index().url, Object.fromEntries(Object.entries({ ...form, page: page > 1 ? String(page) : '' }).filter(([, value]) => value !== '')), { preserveState: true, replace: true });
}

const COLUMNS: UiColumn[] = [
    { key: 'number', label: 'Auditoría', align: 'center', nowrap: true, width: '6rem' },
    { key: 'title', label: 'Nombre', secondary: 'unit_name' },
    { key: 'auditee_name', label: 'Responsable de la unidad', secondary: 'dependency_name' },
    { key: 'team', label: 'Equipo' },
    { key: 'starts_on', label: 'Fechas', align: 'center', nowrap: true },
    { key: 'status', label: 'Estado', align: 'center' },
];

/** Applies a filter that searches as soon as it is chosen. */
function choose(key: 'status' | 'year' | 'mine', value: string | number | boolean) {
    form[key] = String(value);
    search();
}

const statusOptions = [{ value: '', label: 'Todos' }, ...recordOptions(props.statuses)];
const yearOptions = [{ value: '', label: 'Todas' }, ...props.years.map((year) => ({ value: String(year), label: String(year) }))];
const mineOptions = [{ value: '', label: 'Todos' }, { value: '1', label: 'En los que estoy' }];
const activityOptions = computed(() => props.plannable.map((row) => ({ value: row.id, label: `${row.year} · ${row.name} (${shortDate(row.starts_on)} a ${shortDate(row.ends_on)})` })));

function clear() {
    Object.assign(form, { search: '', status: '', year: '', mine: '' });
    search();
}

const open = (number: string | number) => router.visit(show(String(number)).url);

function openWindow() {
    activity.value = props.plannable[0]?.id ?? '';
    team.value = [];
    isOpen.value = true;
}

async function create() {
    const answer = await send(store(), { activity: activity.value, team: team.value });
    if (answer?.id) {
        open(answer.id);
    }
}
</script>

<template>
    <DocumentManagement title="Auditorías internas" :enable-create="can('mipg.internal_audit.direct')" :back-href="moduleIndex().url" @create="openWindow">
        <UiSearchPage
            :columns="COLUMNS" :rows="audits.rows" :total="audits.total" :page="audits.page" :pages="audits.pages > 1 ? audits.pages : 0" empty="No hay auditorías."
            @search="search()" @clear="clear" @page="search" @open="open($event.number)"
        >
            <template #filters>
                <UiInput v-model="form.search" label="Buscar" maxlength="100" placeholder="Número, nombre, unidad o responsable" class="ui-span-2"></UiInput>
                <UiSelect :model-value="form.status" label="Estado" :options="statusOptions" @update:model-value="choose('status', $event)"></UiSelect>
                <UiSelect :model-value="form.year" label="Vigencia" :options="yearOptions" @update:model-value="choose('year', $event)"></UiSelect>
                <UiSelect :model-value="form.mine" label="Equipo" :options="mineOptions" @update:model-value="choose('mine', $event)"></UiSelect>
            </template>
            <template #cell-starts_on="{ row }">{{ shortDate(row.starts_on) }}<span class="ui-secondary">{{ shortDate(row.ends_on) }}</span></template>
            <template #cell-status="{ row }"><UiBadge :tone="AUDIT_BADGES[row.status as keyof typeof AUDIT_BADGES]" :label="row.status_label"></UiBadge><span v-if="row.is_late" class="ui-secondary">Fuera de fecha</span></template>
        </UiSearchPage>

        <template #dialogs>
            <UiModal v-if="isOpen" :model-value="true" size="lg" title="Nueva auditoría" @update:model-value="isOpen = false">
                <UiAlert v-if="!plannable.length" tone="warning" message="Ningún plan aprobado tiene auditorías por abrir."></UiAlert>
                <div v-else class="flex flex-col gap-gap">
                    <UiSelect v-model="activity" label="Auditoría del plan" required :options="activityOptions"></UiSelect>
                    <IaTeamPicker v-model="team" :auditors="auditors"></IaTeamPicker>
                </div>
                <template v-if="plannable.length" #footer><UiButton variant="primary" icon="add" label="Abrir" :disabled="busy" @click="create"></UiButton></template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
