<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiTable, UiTabs, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import IaPlans from '@/office/components/internal-audit/IaPlans.vue';
import { shortDate } from '@/office/formatting/archive';
import { index as moduleIndex } from '@/routes/office/mipg';
import { show } from '@/routes/office/mipg/internal_audit/my_audits';
import { show as showPlan } from '@/routes/office/mipg/internal_audit/my_plans';
import { AUDIT_BADGES, type AuditRow, type ImprovementPlanRow } from '@/office/types/internalAudit';

/** The audits of the units the person answers for, and what each one waits for from them. */
const props = defineProps<{ audits: (AuditRow & { pending: string[] })[]; plans: ImprovementPlanRow[]; notice: string | null }>();

const tab = ref('audits');
const tabs = [{ key: 'audits', label: 'Auditorías', count: props.audits.length }, { key: 'plans', label: 'Planes de mejoramiento', count: props.plans.length }];

const COLUMNS: UiColumn[] = [
    { key: 'number', label: 'Auditoría', align: 'center', nowrap: true, width: '6rem' },
    { key: 'title', label: 'Nombre', secondary: 'unit_name' },
    { key: 'team', label: 'Equipo auditor' },
    { key: 'starts_on', label: 'Fechas', align: 'center', nowrap: true },
    { key: 'pending', label: 'Pendiente' },
    { key: 'status', label: 'Estado', align: 'center' },
];

const open = (number: string) => router.visit(show(number).url);
</script>

<template>
    <DocumentManagement title="Mis auditorías" :back-href="moduleIndex().url">
        <UiAlert v-if="notice" tone="warning" :message="notice"></UiAlert>
        <UiAlert v-else tone="info" message="Las auditorías y los planes de mejoramiento por los que usted responde. Ábralos con doble clic."></UiAlert>
        <UiTabs v-model="tab" :tabs="tabs" lazy>
            <template #panel-audits>
                <UiTable :columns="COLUMNS" :rows="audits" openable empty="No tiene auditorías." @open="open($event.number)">
                    <template #cell-starts_on="{ row }">{{ shortDate(row.starts_on) }}<span class="ui-secondary">{{ shortDate(row.ends_on) }}</span></template>
                    <template #cell-pending="{ row }"><div v-for="task in row.pending" :key="task">{{ task }}</div></template>
                    <template #cell-status="{ row }"><UiBadge :tone="AUDIT_BADGES[row.status as keyof typeof AUDIT_BADGES]" :label="row.status_label"></UiBadge></template>
                </UiTable>
            </template>
            <template #panel-plans>
                <IaPlans :plans="plans" :url-for="(number) => showPlan(number).url"></IaPlans>
            </template>
        </UiTabs>
    </DocumentManagement>
</template>
