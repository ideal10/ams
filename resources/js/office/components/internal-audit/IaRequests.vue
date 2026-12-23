<script setup lang="ts">
import { UiBadge, UiButton, UiDateInput, UiModal, UiTable, UiTextarea, type UiColumn } from '@ideal10/stylebook';
import { computed, reactive, ref } from 'vue';
import IaDocuments from '@/office/components/internal-audit/IaDocuments.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { shortDate } from '@/office/formatting/archive';
import * as audits from '@/routes/office/mipg/internal_audit/audits';
import { REQUEST_BADGES, type InformationRequest } from '@/office/types/internalAudit';

/** The information the audit asks for, and what was handed over. */
const props = defineProps<{ audit: string; requests: InformationRequest[]; canAsk: boolean; today: string }>();
const emit = defineEmits<{ written: [answer: Written | null] }>();

const messages = useMessages();
const { busy, send } = useArchiveRequest();
const isOpen = ref(false);
const current = ref<InformationRequest | null>(null);
const columns = computed((): UiColumn[] => [
    { key: 'number', label: 'N°', align: 'center', width: '5rem' },
    { key: 'description', label: 'Información', secondary: 'requested_by' },
    { key: 'due_on', label: 'Fecha límite', align: 'center', nowrap: true },
    { key: 'answer', label: 'Respuesta' },
    { key: 'status_label', label: 'Estado', align: 'center' },
    ...(props.canAsk ? [{ key: 'actions', label: 'Acciones', align: 'center' as const, nowrap: true }] : []),
]);
const form = reactive({ description: '', due_on: '' });

function open(request: InformationRequest | null) {
    if (props.canAsk && (!request || request.is_pending)) {
        current.value = request;
        Object.assign(form, { description: request?.description ?? '', due_on: request?.due_on ?? '' });
        isOpen.value = true;
    }
}

async function save() {
    const answer = await send(current.value ? audits.update_request({ audit: props.audit, information: current.value.id }) : audits.store_request(props.audit), { ...form });
    isOpen.value = !answer;
    emit('written', answer);
}

async function remove(request: InformationRequest) {
    if (await messages.confirm(`¿Eliminar la solicitud ${request.number}?`)) {
        emit('written', await send(audits.delete_request({ audit: props.audit, information: request.id })));
    }
}

async function sendBack(request: InformationRequest) {
    const reason = await messages.ask(`¿Devolver la solicitud ${request.number}?`, 'Qué falta', { button: 'Devolver', maxlength: 1000, missing: 'Escriba qué falta.' });
    if (reason) {
        emit('written', await send(audits.review_request({ audit: props.audit, information: request.id }), { reason }));
    }
}

const accept = async (request: InformationRequest) => emit('written', await send(audits.review_request({ audit: props.audit, information: request.id })));
</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col gap-gap">
        <div v-if="canAsk" class="flex gap-1"><UiButton icon="add" label="Solicitud" @click="open(null)"></UiButton></div>
        <UiTable
            :columns="columns"
            :rows="requests"
            :openable="canAsk"
            empty="No se ha pedido información."
            @open="(row) => open(row as InformationRequest)"
        >
            <template #cell-due_on="{ row }">
                {{ shortDate(row.due_on) }}
                <span v-if="row.is_late" class="ui-secondary">Vencida</span>
            </template>
            <template #cell-answer="{ row }">
                {{ row.answer }}
                <span v-if="row.answered_at" class="ui-secondary">{{ row.answered_by }} · {{ row.answered_at }}</span>
                <span v-if="row.return_reason" class="ui-secondary">Devuelta: {{ row.return_reason }}</span>
                <IaDocuments :documents="row.documents" :url-for="(id) => audits.document({ audit, document: id }).url"></IaDocuments>
            </template>
            <template #cell-status_label="{ row }"><UiBadge :tone="REQUEST_BADGES[(row as InformationRequest).status]" :label="row.status_label"></UiBadge></template>
            <template #cell-actions="{ row }">
                <span class="inline-flex gap-1" @dblclick.stop>
                    <template v-if="row.status === 'answered'">
                        <UiButton variant="primary" size="sm" icon="check" icon-only label="Recibir" title="Recibir" :disabled="busy" @click="accept(row)"></UiButton>
                        <UiButton variant="danger-outline" size="sm" icon="ban" icon-only label="Devolver" title="Devolver" :disabled="busy" @click="sendBack(row)"></UiButton>
                    </template>
                    <UiButton v-if="row.status === 'open'" variant="danger-outline" size="sm" icon="trash" icon-only label="Eliminar" title="Eliminar" :disabled="busy" @click="remove(row)"></UiButton>
                </span>
            </template>
        </UiTable>
        <UiModal v-model="isOpen" :title="current ? `Solicitud ${current.number}` : 'Nueva solicitud'">
            <div class="flex flex-col gap-gap">
                <UiTextarea id="request-description" v-model="form.description" label="Información que se pide" :rows="5" maxlength="5000" required></UiTextarea>
                <UiDateInput id="request-due" v-model="form.due_on" label="Fecha límite" :min="today" required></UiDateInput>
            </div>
            <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="save"></UiButton></template>
        </UiModal>
    </div>
</template>
