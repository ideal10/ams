<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { UiAlert, UiButton, UiDateInput, UiFormGrid, UiInput, UiSelect, UiTable, UiTextarea } from '@ideal10/stylebook';
import Modal from '@/shared/components/Modal.vue';
import IaDocuments from '@/office/components/internal-audit/IaDocuments.vue';
import IaFilePicker from '@/office/components/internal-audit/IaFilePicker.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { shortDate } from '@/office/formatting/archive';
import * as staff from '@/routes/office/mipg/internal_audit/improvement_plans';
import * as mine from '@/routes/office/mipg/internal_audit/my_plans';
import type { ImprovementAction } from '@/office/types/internalAudit';

/** An action of an approved plan: what its unit reports and internal control verifies. */
const props = defineProps<{ plan: string; action: ImprovementAction; isMine: boolean; canVerify: boolean; directs: boolean; today: string; maxUploads: number }>();
const emit = defineEmits<{ written: [answer: Written | null]; close: [] }>();

const messages = useMessages();
const { busy, send } = useArchiveRequest();
const at = { plan: props.plan, action: props.action.id };
/** Its unit writes from Mis Auditorías; internal control, for the plans it brought. */
const routes = props.isMine ? mine : staff;

type Form = 'report' | 'change' | 'verify';
const open = ref<Form | null>(null);
const report = reactive({ date: props.today, percent: 100, description: '' });
const files = ref<File[]>([]);
const change = reactive({ ends_on: '', action: props.action.action, reason: '' });
const verification = reactive({ done_on: props.action.done_on ?? props.today, goal_percent: 100, is_recurrent: false, verification: '' });

const progressColumns = [
    { key: 'date', label: 'Fecha', width: '7rem', align: 'center' as const, nowrap: true, format: (value: string) => shortDate(value) },
    { key: 'percent', label: 'Avance', width: '5rem', align: 'center' as const },
    { key: 'description', label: 'Qué se hizo' },
];

const isRequested = computed(() => props.action.change_status === 'requested');
const canChange = computed(() => props.action.can_execute && ['', 'rejected'].includes(props.action.change_status));

async function save() {
    if (open.value === 'report') {
        emit('written', await send(routes.report(at), { ...report, files: files.value }));
    } else if (open.value === 'change') {
        emit('written', await send(routes.request_change(at), { ...change, action: change.action === props.action.action ? '' : change.action }));
    } else {
        emit('written', await send(staff.verify(at), { ...verification }));
    }
}

async function sendBack() {
    const reason = await messages.ask('¿Devolver la acción?', 'Qué falta', { button: 'Devolver', maxlength: 5000, missing: 'Escriba qué falta.' });
    if (reason) {
        emit('written', await send(staff.return_action(at), { reason }));
    }
}

async function decide(isApproved: boolean) {
    const record = await messages.ask(isApproved ? '¿El Comité aprobó la modificación?' : '¿El Comité negó la modificación?', 'Número del acta', { button: 'Registrar', maxlength: 50, missing: 'Escriba el acta.' });
    if (record) {
        emit('written', await send(staff.decide_change(at), { is_approved: isApproved, record }));
    }
}
</script>

<template>
    <Modal :model-value="true" size="lg" :title="`Acción ${action.number} · ${action.status_label}`" @update:model-value="$emit('close')">
        <div class="flex flex-col gap-3">
            <dl class="ui-details">
                <div class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">Hallazgo</dt><dd class="ui-details__value">{{ [action.finding_code, action.finding_description].filter(Boolean).join(' · ') }}</dd></div>
                <div class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">Causa raíz</dt><dd class="ui-details__value">{{ action.cause }}</dd></div>
                <div class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">Acción {{ action.kind_label.toLowerCase() }}</dt><dd class="ui-details__value">{{ action.action }}</dd></div>
                <div class="ui-details__item"><dt class="ui-details__term">Meta</dt><dd class="ui-details__value">{{ action.goal }}</dd></div>
                <div class="ui-details__item"><dt class="ui-details__term">Indicador</dt><dd class="ui-details__value">{{ action.indicator }}</dd></div>
                <div class="ui-details__item"><dt class="ui-details__term">Responsable</dt><dd class="ui-details__value">{{ action.responsible_name }}</dd></div>
                <div class="ui-details__item"><dt class="ui-details__term">Fechas</dt><dd class="ui-details__value">{{ shortDate(action.starts_on) }} a {{ shortDate(action.ends_on) }}<template v-if="action.original_ends_on"> (antes {{ shortDate(action.original_ends_on) }}, acta {{ action.change_record }})</template></dd></div>
                <div v-if="action.change_status === 'requested' || action.change_status === 'rejected'" class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">Modificación {{ isRequested ? 'por decidir' : `negada, acta ${action.change_record}` }}</dt><dd class="ui-details__value">Hasta el {{ shortDate(action.change_ends_on) }}. {{ action.change_reason }}<span v-if="action.change_action" class="block">Nueva acción: {{ action.change_action }}</span></dd></div>
                <div v-if="action.verification" class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">{{ action.verified_at ? 'Verificación' : 'Devuelta por Control Interno' }}</dt><dd class="ui-details__value">{{ action.verification }}<span v-if="action.verified_at" class="block text-note text-muted">Efectividad {{ action.effectiveness }} % · {{ action.verified_by }} · {{ action.verified_at }}</span></dd></div>
            </dl>
            <UiTable dense :columns="progressColumns" :rows="action.progress" empty="Sin avances.">
                <template #cell-percent="{ row }">{{ row.percent }} %</template>
                <template #cell-description="{ row }">{{ row.description }}<span class="block text-note text-muted">{{ row.author }} · {{ row.created_at }}</span><IaDocuments :documents="row.documents" :url-for="(id) => routes.document({ plan, document: id }).url"></IaDocuments></template>
            </UiTable>

            <template v-if="open === 'report'">
                <UiFormGrid :columns="3">
                    <UiDateInput v-model="report.date" label="Fecha" required :max="today"></UiDateInput>
                    <UiInput v-model="report.percent" type="number" min="0" max="100" label="Avance %" hint="100 la reporta cumplida" required></UiInput>
                    <UiTextarea v-model="report.description" class="ui-span-full" label="Qué se hizo" required :rows="3" :maxlength="5000"></UiTextarea>
                </UiFormGrid>
                <IaFilePicker v-model="files" :max-uploads="maxUploads"></IaFilePicker>
            </template>
            <UiFormGrid v-if="open === 'change'" :columns="3">
                <UiAlert class="ui-span-full" tone="info">Se pide una sola vez y la decide el Comité.</UiAlert>
                <UiDateInput v-model="change.ends_on" label="Nueva fecha de fin" required :min="today"></UiDateInput>
                <UiTextarea v-model="change.action" class="ui-span-full" label="Acción" required :rows="3" :maxlength="5000"></UiTextarea>
                <UiInput v-model="change.reason" class="ui-span-full" label="Justificación" required :maxlength="1000"></UiInput>
            </UiFormGrid>
            <UiFormGrid v-if="open === 'verify'" :columns="3">
                <UiDateInput v-model="verification.done_on" label="Se cumplió el" required :max="today"></UiDateInput>
                <UiInput v-model="verification.goal_percent" type="number" min="0" max="100" label="Cumplimiento de la meta %" required></UiInput>
                <UiSelect v-model="verification.is_recurrent" label="¿El hallazgo se repitió?" required :options="[{ value: false, label: 'No' }, { value: true, label: 'Sí' }]"></UiSelect>
                <UiTextarea v-model="verification.verification" class="ui-span-full" label="Cómo se verificó" required :rows="3" :maxlength="5000"></UiTextarea>
            </UiFormGrid>
        </div>

        <template #footer>
            <template v-if="open">
                <UiButton label="Volver" @click="open = null"></UiButton>
                <UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="save"></UiButton>
            </template>
            <template v-else>
                <UiButton v-if="canChange" icon="list" label="Pedir modificación" @click="open = 'change'"></UiButton>
                <template v-if="directs && isRequested">
                    <UiButton icon="ban" label="Negar modificación" :disabled="busy" @click="decide(false)"></UiButton>
                    <UiButton icon="check" label="Aprobar modificación" :disabled="busy" @click="decide(true)"></UiButton>
                </template>
                <UiButton v-if="action.can_execute" variant="primary" icon="upload" label="Reportar avance" @click="open = 'report'"></UiButton>
                <template v-if="canVerify && action.status === 'reported'">
                    <UiButton variant="danger" icon="undo" label="Devolver" :disabled="busy" @click="sendBack"></UiButton>
                    <UiButton variant="primary" icon="check" label="Verificar" @click="open = 'verify'"></UiButton>
                </template>
            </template>
        </template>
    </Modal>
</template>
