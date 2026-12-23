<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { UiButton, UiDateInput, UiFormGrid, UiInput } from '@ideal10/stylebook';
import Modal from '@/shared/components/Modal.vue';
import IaDocuments from '@/office/components/internal-audit/IaDocuments.vue';
import IaFilePicker from '@/office/components/internal-audit/IaFilePicker.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { shortDate } from '@/office/formatting/archive';
import { deliver, destroy, document, reopen, update } from '@/routes/office/mipg/internal_audit/legal_reports';
import type { LegalReport } from '@/office/types/internalAudit';

/** A report of the calendar: when it is due and how it was delivered. */
const props = defineProps<{ report: LegalReport; canDeliver: boolean; canPlan: boolean; today: string; maxUploads: number }>();
const emit = defineEmits<{ written: [answer: Written | null]; close: [] }>();

const messages = useMessages();
const { busy, send } = useArchiveRequest();
const { id } = props.report;
const isPending = computed(() => !props.report.done_on);
const isApplicable = computed(() => !props.report.not_applicable_reason);
const isPlanning = ref(false);
const delivery = reactive({ done_on: props.today, url: props.report.url, notes: props.report.notes });
const files = ref<File[]>([]);
const form = reactive({ due_on: props.report.due_on ?? '', not_applicable_reason: props.report.not_applicable_reason });

const save = async () => emit('written', await (isPlanning.value ? send(update(id), { ...form }) : send(deliver(id), { ...delivery, files: files.value })));

async function remove() {
    if (await messages.confirm('¿Quitar el informe del calendario?')) {
        emit('written', await send(destroy(id)));
    }
}

async function open() {
    if (await messages.confirm('¿Dejarlo pendiente otra vez?', 'Se eliminan los archivos que se presentaron.')) {
        emit('written', await send(reopen(id)));
    }
}
</script>

<template>
    <Modal :model-value="true" size="lg" :title="report.name" @update:model-value="$emit('close')">
        <div class="flex flex-col gap-3">
            <dl class="ui-details">
                <div class="ui-details__item"><dt class="ui-details__term">Periodo</dt><dd class="ui-details__value">{{ report.period }}</dd></div>
                <div class="ui-details__item"><dt class="ui-details__term">Fecha límite</dt><dd class="ui-details__value">{{ shortDate(report.due_on) || 'Por definir' }}</dd></div>
                <div class="ui-details__item"><dt class="ui-details__term">Destinatario</dt><dd class="ui-details__value">{{ report.addressee }}</dd></div>
                <div class="ui-details__item"><dt class="ui-details__term">Norma</dt><dd class="ui-details__value">{{ report.legal_basis }}</dd></div>
                <div v-if="report.kind_notes" class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">Tenga en cuenta</dt><dd class="ui-details__value">{{ report.kind_notes }}</dd></div>
                <div v-if="!isApplicable" class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">No aplica</dt><dd class="ui-details__value">{{ report.not_applicable_reason }}</dd></div>
                <template v-if="!isPending">
                    <div class="ui-details__item"><dt class="ui-details__term">Presentado</dt><dd class="ui-details__value">{{ shortDate(report.done_on) }} · {{ report.delivered_by }}</dd></div>
                    <div v-if="report.url" class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">Publicado en</dt><dd class="ui-details__value"><a class="text-primary hover:underline" :href="report.url" target="_blank" rel="noopener noreferrer">{{ report.url }}</a></dd></div>
                    <div v-if="report.notes" class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">Observaciones</dt><dd class="ui-details__value">{{ report.notes }}</dd></div>
                </template>
            </dl>
            <IaDocuments v-if="report.documents.length" :documents="report.documents" :url-for="(key) => document({ report: id, document: key }).url"></IaDocuments>
            <UiFormGrid v-if="isPlanning" :columns="3">
                <UiDateInput v-model="form.due_on" label="Fecha límite"></UiDateInput>
                <UiInput v-model="form.not_applicable_reason" class="ui-span-2" label="Por qué no aplica" hint="déjelo vacío si aplica" :maxlength="500"></UiInput>
            </UiFormGrid>
            <template v-else-if="canDeliver && isPending && isApplicable">
                <UiFormGrid :columns="3">
                    <UiDateInput v-model="delivery.done_on" label="Presentado el" required :max="today"></UiDateInput>
                    <UiInput v-model="delivery.url" class="ui-span-2" type="url" label="Dirección donde quedó" :required="report.is_published" :maxlength="500" placeholder="https://"></UiInput>
                    <UiInput v-model="delivery.notes" class="ui-span-full" label="Observaciones" :maxlength="1000"></UiInput>
                </UiFormGrid>
                <IaFilePicker v-model="files" :max-uploads="maxUploads"></IaFilePicker>
            </template>
        </div>

        <template #footer>
            <template v-if="isPlanning">
                <UiButton label="Volver" @click="isPlanning = false"></UiButton>
                <UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="save"></UiButton>
            </template>
            <template v-else>
                <template v-if="canPlan && isPending">
                    <UiButton variant="danger" icon="trash" label="Quitar" :disabled="busy" @click="remove"></UiButton>
                    <UiButton icon="list" label="Fecha o no aplica" @click="isPlanning = true"></UiButton>
                </template>
                <UiButton v-if="canPlan && !isPending" icon="undo" label="Dejar pendiente" :disabled="busy" @click="open"></UiButton>
                <UiButton v-if="canDeliver && isPending && isApplicable" variant="primary" icon="check" label="Presentado" :disabled="busy" @click="save"></UiButton>
            </template>
        </template>
    </Modal>
</template>
