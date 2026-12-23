<script setup lang="ts">
import { UiAlert, UiButton, UiFormGrid, UiInput, UiModal, UiSelect, UiTextarea } from '@ideal10/stylebook';
import { computed, reactive, ref } from 'vue';
import IaDocuments from '@/office/components/internal-audit/IaDocuments.vue';
import IaFilePicker from '@/office/components/internal-audit/IaFilePicker.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import * as audits from '@/routes/office/mipg/internal_audit/audits';
import type { AuditDocument, AuditOptions, AuditTest } from '@/office/types/internalAudit';

/** The working paper of a test: what was found, its evidence and its review. */
const props = defineProps<{ audit: string; test: AuditTest; options: AuditOptions; canWork: boolean }>();
const emit = defineEmits<{ written: [answer: Written | null]; close: [] }>();

const messages = useMessages();
const { busy, send } = useArchiveRequest();
const at = { audit: props.audit, test: props.test.id };
const form = reactive({ result: props.test.result, sources: props.test.sources, details: props.test.details ?? '', conclusion: props.test.conclusion ?? '' });
const files = ref<File[]>([]);
const resultOptions = computed(() => Object.entries(props.options.results).map(([value, label]) => ({ value, label })));
const isEditable = computed(() => props.canWork && !props.test.finished_at);

async function save() {
    const answer = await send(audits.save_paper(at), { ...form, files: files.value });
    // They are kept already: a second save does not send them again.
    files.value = answer ? [] : files.value;

    return answer;
}

async function finish() {
    if (await messages.confirm('¿Terminar el papel de trabajo?', 'Se guarda y ya no se cambia, salvo que quien lo revise lo devuelva.') && await save()) {
        emit('written', await send(audits.finish_paper(at)));
    }
}

async function sendBack() {
    const note = await messages.ask('¿Devolver el papel de trabajo?', 'Qué falta', { button: 'Devolver', maxlength: 1000, missing: 'Escriba qué falta.' });
    if (note) {
        emit('written', await send(audits.review_paper(at), { note }));
    }
}

async function remove(document: AuditDocument) {
    if (await messages.confirm(`¿Eliminar «${document.name}»?`)) {
        emit('written', await send(audits.delete_document({ audit: props.audit, document: document.id })));
    }
}
</script>

<template>
    <UiModal :model-value="true" size="xl" :title="`Papel de trabajo ${test.number} · ${test.name}`" @close="$emit('close')">
        <div class="flex flex-col gap-gap">
            <UiAlert v-if="test.review_note && !test.finished_at" tone="danger" :message="`Devuelto: ${test.review_note}`"></UiAlert>
            <dl class="grid grid-cols-1 gap-x-4 gap-y-1 text-note sm:grid-cols-2">
                <div class="sm:col-span-2"><dt class="text-caption text-muted">Criterio</dt><dd>{{ test.criterion }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-caption text-muted">Procedimiento</dt><dd>{{ test.procedure }}</dd></div>
                <div><dt class="text-caption text-muted">Tipo</dt><dd>{{ test.kind_label }}</dd></div>
                <div><dt class="text-caption text-muted">Muestreo</dt><dd>{{ [test.sampling_label, test.sample && `${test.sample} de ${test.population}`, test.sampling_reason].filter(Boolean).join(' · ') }}</dd></div>
                <div v-if="test.finished_at"><dt class="text-caption text-muted">Terminado</dt><dd>{{ test.finished_at }} · {{ test.finished_by }}</dd></div>
                <div v-if="test.reviewed_at"><dt class="text-caption text-muted">Revisado</dt><dd>{{ test.reviewed_at }} · {{ test.reviewed_by }}</dd></div>
            </dl>
            <UiFormGrid :columns="3">
                <UiSelect id="paper-result" v-model="form.result" label="Resultado" :options="resultOptions" :disabled="!isEditable" required></UiSelect>
                <UiInput id="paper-sources" v-model="form.sources" class="ui-span-2" label="Fuentes" hint="de dónde salió la información" :maxlength="1000" :disabled="!isEditable" required></UiInput>
                <UiTextarea id="paper-details" v-model="form.details" class="ui-span-full" label="Detalle" hint="qué se hizo y qué se encontró" :rows="6" maxlength="20000" :disabled="!isEditable" required></UiTextarea>
                <UiTextarea id="paper-conclusion" v-model="form.conclusion" class="ui-span-full" label="Conclusión" :rows="3" maxlength="5000" :disabled="!isEditable" required></UiTextarea>
            </UiFormGrid>
            <IaDocuments :documents="test.documents" :url-for="(id) => audits.document({ audit, document: id }).url" :can-delete="isEditable" empty="Sin evidencia." @delete="remove"></IaDocuments>
            <IaFilePicker v-if="isEditable" v-model="files" :max-uploads="options.maxUploads"></IaFilePicker>
        </div>
        <template v-if="canWork" #footer>
            <template v-if="isEditable">
                <UiButton icon="lock" label="Terminar" :disabled="busy" @click="finish"></UiButton>
                <UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="async () => $emit('written', await save())"></UiButton>
            </template>
            <template v-else>
                <UiButton variant="danger-outline" icon="ban" label="Devolver" :disabled="busy" @click="sendBack"></UiButton>
                <UiButton v-if="!test.reviewed_at" variant="primary" icon="check" label="Revisado" :disabled="busy" @click="async () => $emit('written', await send(audits.review_paper(at)))"></UiButton>
            </template>
        </template>
    </UiModal>
</template>
