<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiDateInput, UiInput, UiModal, UiTable, UiTextarea, type UiColumn } from '@ideal10/stylebook';
import { openUrl } from '@/shared/embed/bridge';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import IaActionDialog from '@/office/components/internal-audit/IaActionDialog.vue';
import IaActionFollowUp from '@/office/components/internal-audit/IaActionFollowUp.vue';
import IaPlanHeaderDialog from '@/office/components/internal-audit/IaPlanHeaderDialog.vue';
import IaRecordHeader from '@/office/components/internal-audit/IaRecordHeader.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { shortDate } from '@/office/formatting/archive';
import * as staff from '@/routes/office/mipg/internal_audit/improvement_plans';
import * as mine from '@/routes/office/mipg/internal_audit/my_plans';
import { index as myAudits } from '@/routes/office/mipg/internal_audit/my_audits';
import { ACTION_BADGES, PLAN_BADGES, type ImprovementAction, type ImprovementPlanDetail } from '@/office/types/internalAudit';

/** An improvement plan, for internal control and, from Mis Auditorías, for its unit. */
const props = defineProps<{ plan: ImprovementPlanDetail; isMine: boolean; sources: Record<string, string>; kinds: Record<string, string>; today: string; maxUploads: number }>();

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const number = props.plan.number;
const routes = props.isMine ? mine : staff;
const list = props.isMine ? myAudits().url : staff.index().url;
const audits = !props.isMine && can('mipg.internal_audit.audit');
const directs = !props.isMine && can('mipg.internal_audit.direct');
const status = computed(() => props.plan.status);

type Window = 'header' | 'action' | 'follow' | 'opinion' | 'approve';
const open = ref<Window | null>(null);
const current = ref<ImprovementAction | null>(null);
const opinion = ref('');
const approval = reactive({ record: '', date: '' });

const headerItems = computed(() => [
    { label: 'Fuente', value: `${props.plan.source_label} · ${props.plan.source_reference}` },
    { label: 'Responsable', value: props.plan.responsible_name },
    props.plan.approved_on ? { label: 'Acta', value: `${props.plan.approval_record} · ${shortDate(props.plan.approved_on)}` } : { label: 'Formulado', value: shortDate(props.plan.formulated_on) },
]);

const COLUMNS = computed<UiColumn[]>(() => [
    { key: 'number', label: 'N°', align: 'center', width: '4rem' },
    { key: 'finding_code', label: 'Hallazgo' },
    { key: 'action', label: 'Acción' },
    { key: 'responsible_name', label: 'Responsable' },
    { key: 'starts_on', label: 'Fechas', align: 'center', nowrap: true },
    { key: 'percent', label: 'Avance', align: 'center', nowrap: true, format: (value) => `${value} %` },
    { key: 'status', label: 'Estado', align: 'center' },
]);

const HELP: Record<ImprovementPlanDetail['status'], string> = {
    draft: 'La unidad escribe una acción por cada hallazgo y envía el plan.',
    submitted: 'Control Interno da su concepto, que no es una aprobación. El plan lo aprueba el Comité.',
    approved: 'La unidad reporta los avances con su evidencia y Control Interno los verifica. Abra una acción con doble clic.',
    closed: 'Todas las acciones se verificaron.',
};

async function finish(answer: Written | null) {
    if (answer) {
        await messages.success(answer.message);
        open.value = null;
        router.reload();
    }
}

function openAction(action: ImprovementAction | null) {
    current.value = action;
    open.value = props.plan.can_formulate ? 'action' : 'follow';
}

const saveHeader = async (data: Record<string, unknown>) => finish(await send(staff.update(number), data));
const saveAction = async (data: Record<string, unknown>) => finish(await send(current.value ? routes.update_action({ plan: number, action: current.value.id }) : routes.store_action(number), data));
const saveOpinion = async () => finish(await send(staff.opinion(number), { opinion: opinion.value }));
const approve = async () => finish(await send(staff.approve(number), { ...approval }));

async function removeAction(action: ImprovementAction) {
    if (await messages.confirm(`¿Eliminar la acción ${action.number}?`)) {
        finish(await send(routes.delete_action({ plan: number, action: action.id })));
    }
}

async function submit() {
    if (await messages.confirm('¿Enviar el plan?', 'Ya no se cambia, salvo que lo devuelvan.')) {
        finish(await send(routes.submit(number)));
    }
}

async function sendBack() {
    const reason = await messages.ask('¿Devolver el plan a la unidad?', 'Qué debe cambiar', { button: 'Devolver', maxlength: 2000 });
    if (reason) {
        finish(await send(staff.send_back(number), { reason }));
    }
}

function openOpinion() {
    opinion.value = props.plan.opinion ?? '';
    open.value = 'opinion';
}

function openApproval() {
    Object.assign(approval, { record: '', date: props.today });
    open.value = 'approve';
}
</script>

<template>
    <DocumentManagement title="Plan de mejoramiento" :search-href="list" :back-href="list" enable-pdf-export @pdf-export="openUrl(routes.pdf(number).url, '_blank')">
        <UiAlert tone="info" :message="HELP[status]"></UiAlert>
        <UiAlert v-if="plan.return_reason && status === 'draft'" tone="warning" :message="`Devuelto: ${plan.return_reason}`"></UiAlert>
        <IaRecordHeader :items="headerItems">
            <template #heading>
                <strong>{{ number }}</strong>
                <UiBadge :tone="PLAN_BADGES[status as keyof typeof PLAN_BADGES]" :label="plan.status_label"></UiBadge>
                <span class="text-muted">{{ plan.unit_name }}</span>
            </template>
            <template v-if="plan.can_formulate">
                <UiButton v-if="audits && !plan.audit" icon="list" label="Encabezado" @click="open = 'header'"></UiButton>
                <UiButton icon="add" label="Acción" @click="openAction(null)"></UiButton>
                <UiButton v-if="plan.actions.length" variant="primary" icon="upload" label="Enviar" :disabled="busy" @click="submit"></UiButton>
            </template>
            <template v-if="status === 'submitted'">
                <UiButton v-if="directs" variant="danger-outline" icon="undo" label="Devolver" :disabled="busy" @click="sendBack"></UiButton>
                <UiButton v-if="audits" :variant="plan.opinion ? 'outline' : 'primary'" icon="document" label="Concepto" @click="openOpinion"></UiButton>
                <UiButton v-if="directs && plan.opinion" variant="primary" icon="check" label="Aprobado por el Comité" @click="openApproval"></UiButton>
            </template>
        </IaRecordHeader>
        <UiAlert v-if="plan.opinion" tone="info" :message="`Concepto de Control Interno (${plan.opinion_by}, ${plan.opinion_at}): ${plan.opinion}`"></UiAlert>
        <UiTable :columns="COLUMNS" :rows="plan.actions" openable :removable="plan.can_formulate" empty="El plan todavía no tiene acciones." @open="openAction" @remove="removeAction">
            <template #cell-finding_code="{ row }">{{ row.finding_code }}<span class="ui-secondary">{{ row.finding_description }}</span></template>
            <template #cell-action="{ row }">{{ row.action }}<span class="ui-secondary">{{ row.kind_label }} · Meta: {{ row.goal }}</span></template>
            <template #cell-starts_on="{ row }">{{ shortDate(row.starts_on) }}<span class="ui-secondary">{{ shortDate(row.ends_on) }}</span><span v-if="row.change_status === 'requested'" class="ui-secondary">Piden modificarla</span></template>
            <template #cell-status="{ row }"><UiBadge :tone="ACTION_BADGES[row.status as keyof typeof ACTION_BADGES]" :label="row.status_label"></UiBadge><span v-if="row.effectiveness !== null" class="ui-secondary">Efectividad {{ row.effectiveness }} %</span></template>
        </UiTable>

        <template #dialogs>
            <IaPlanHeaderDialog v-if="open === 'header'" :plan="plan" :sources="sources" :today="today" :busy="busy" @save="saveHeader" @close="open = null"></IaPlanHeaderDialog>
            <IaActionDialog v-if="open === 'action'" :plan="plan" :action="current" :kinds="kinds" :employees-url="isMine ? mine.employees().url : undefined" :busy="busy" @save="saveAction" @close="open = null"></IaActionDialog>
            <IaActionFollowUp v-if="open === 'follow' && current" :plan="number" :action="current" :is-mine="isMine" :can-verify="audits" :directs="directs" :today="today" :max-uploads="maxUploads" @written="finish" @close="open = null"></IaActionFollowUp>
            <UiModal v-if="open === 'opinion'" :model-value="true" size="lg" title="Concepto de Control Interno" @update:model-value="open = null">
                <div class="flex flex-col gap-gap">
                    <UiAlert tone="info" message="Si las acciones atacan la causa raíz, y si la meta y el indicador se pueden comprobar."></UiAlert>
                    <UiTextarea v-model="opinion" label="Concepto" required :rows="6" maxlength="5000"></UiTextarea>
                </div>
                <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="saveOpinion"></UiButton></template>
            </UiModal>
            <UiModal v-if="open === 'approve'" :model-value="true" title="Aprobación del Comité" @update:model-value="open = null">
                <div class="flex flex-col gap-gap">
                    <UiDateInput v-model="approval.date" label="Fecha del acta" required :max="today"></UiDateInput>
                    <UiInput v-model="approval.record" label="Número del acta" required maxlength="50"></UiInput>
                </div>
                <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="approve"></UiButton></template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
