<script setup lang="ts">
import { reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiFilters, UiInput, UiSegmented, UiSelect } from '@ideal10/stylebook';
import { downloadFile } from '@/shared/embed/bridge';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import IaPlanHeaderDialog from '@/office/components/internal-audit/IaPlanHeaderDialog.vue';
import IaPlans from '@/office/components/internal-audit/IaPlans.vue';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { recordOptions } from '@/office/formatting/internalAudit';
import { index as moduleIndex } from '@/routes/office/mipg';
import { excel, index, show, store } from '@/routes/office/mipg/internal_audit/improvement_plans';
import type { ImprovementPlanRow } from '@/office/types/internalAudit';

/** The improvement plans of every source, and what their actions warn about. */
const props = defineProps<{
    plans: ImprovementPlanRow[];
    filters: { search: string; source: string; status: string; alert: string };
    alerts: Record<string, number>;
    alertLabels: Record<string, string>;
    sources: Record<string, string>;
    statuses: Record<string, string>;
    today: string;
}>();

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const form = reactive({ ...props.filters });
const isOpen = ref(false);
const query = () => Object.fromEntries(Object.entries(form).filter(([, value]) => value !== ''));
const search = () => router.get(index().url, query(), { preserveState: true, replace: true });

function clear() {
    Object.assign(form, { search: '', source: '', status: '', alert: '' });
    search();
}

const sourceOptions = [{ value: '', label: 'Todas' }, ...recordOptions(props.sources)];
const statusOptions = [{ value: '', label: 'Todos' }, ...recordOptions(props.statuses)];
const alertOptions = Object.entries(props.alertLabels).map(([value, label]) => ({ value, label: `${label} (${props.alerts[value]})` }));

/** Applies a filter that searches as soon as it is chosen. */
function pick(key: 'source' | 'status', value: string | number | boolean) {
    form[key] = String(value);
    search();
}

function choose(alert: string) {
    form.alert = form.alert === alert ? '' : alert;
    search();
}

async function create(data: Record<string, unknown>) {
    const answer = await send(store(), data);
    if (answer?.id) {
        router.visit(show(String(answer.id)).url);
    }
}
</script>

<template>
    <DocumentManagement title="Planes de mejoramiento" :enable-create="can('mipg.internal_audit.audit')" enable-excel-export :back-href="moduleIndex().url" @create="isOpen = true" @excel-export="downloadFile(excel({ query: query() }).url, messages.alert)">
        <UiFilters @search="search()" @clear="clear">
            <UiInput v-model="form.search" label="Buscar" maxlength="100" placeholder="Número, informe, unidad o responsable" class="ui-span-2"></UiInput>
            <UiSelect :model-value="form.source" label="Fuente" :options="sourceOptions" @update:model-value="pick('source', $event)"></UiSelect>
            <UiSelect :model-value="form.status" label="Estado" :options="statusOptions" @update:model-value="pick('status', $event)"></UiSelect>
        </UiFilters>
        <UiSegmented :model-value="form.alert" :options="alertOptions" aria-label="Acciones que avisan" @update:model-value="choose(String($event))"></UiSegmented>
        <h2 class="ui-page__title">Resultados: {{ plans.length }}</h2>
        <IaPlans :plans="plans" :url-for="(number) => show(number).url"></IaPlans>

        <template #dialogs><IaPlanHeaderDialog v-if="isOpen" :plan="null" :sources="sources" :today="today" :busy="busy" @save="create" @close="isOpen = false"></IaPlanHeaderDialog></template>
    </DocumentManagement>
</template>
