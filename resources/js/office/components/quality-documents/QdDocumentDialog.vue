<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { UiAlert, UiButton, UiFormGrid, UiInput, UiSegmented, UiSelect, UiTextarea } from '@ideal10/stylebook';
import DateField from '@/shared/components/date-picker/DateField.vue';
import Modal from '@/shared/components/Modal.vue';
import IaFilePicker from '@/office/components/internal-audit/IaFilePicker.vue';
import IaPersonField from '@/office/components/internal-audit/IaPersonField.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { add_version, employees, store, update } from '@/routes/office/mipg/quality_documents';
import type { QualityDocumentDetail, QualityOption, QualityProcessOption, QualityTypeOption } from '@/office/types/qualityDocuments';

/** Creates a document, adds a version to it, or corrects it with its latest version. */
const props = defineProps<{ mode: 'create' | 'version' | 'correct'; document?: QualityDocumentDetail; processes: QualityProcessOption[]; types: QualityTypeOption[]; policies: QualityOption[]; today: string }>();
const emit = defineEmits<{ written: [answer: Written]; close: [] }>();

const messages = useMessages();
const { busy, send } = useArchiveRequest();
const { mode, document: current } = props;
const latest = current?.versions[0];
/** A new version starts without what only the previous one had. */
const kept = mode === 'correct' ? latest : undefined;

const form = reactive({
    process: current?.process_number ?? null, type: current?.type_number ?? null, policy: current?.policy_number ?? null, title: current?.title ?? '', alternate_code: current?.alternate_code ?? '',
    version: kept ? kept.version : (current?.next_version ?? '1.0'), approved_on: kept?.approved_on ?? (mode === 'correct' ? '' : props.today), is_change: kept?.is_change ?? mode === 'version', changes: kept?.changes ?? '',
    responsible: latest?.responsible_identification ?? '',
});
const responsibleName = ref(latest?.responsible_name ?? '');
const files = ref<File[]>([]);

const isPolicy = computed(() => props.types.find(({ number }) => number === form.type)?.is_policy ?? false);
const asksProcess = mode === 'create' || (mode === 'correct' && current?.process_number === null);
const changeOptions = [{ value: true, label: 'Sí' }, { value: false, label: 'No' }];
const processOptions = computed(() => props.processes.filter((process) => process.is_active || mode === 'correct').map((process) => ({ value: process.number, label: `${process.prefix} - ${process.name}` })));
const typeOptions = computed(() => props.types.filter((type) => type.is_active).map((type) => ({ value: type.number, label: type.name })));
const policyOptions = computed(() => props.policies.filter((policy) => policy.is_active || policy.number === current?.policy_number).map((policy) => ({ value: policy.number, label: policy.name })));

/** The select reports an empty choice as an empty string; the form keeps it as null. */
function choice(value: string | number | boolean): number | null {
    return value === '' ? null : Number(value);
}

const TITLES = { create: 'Nuevo documento', version: 'Nueva versión', correct: 'Corregir documento' };

function missing(): string {
    return [
        mode === 'create' && !form.process ? 'el proceso' : '', mode === 'create' && !form.type ? 'el tipo' : '', mode !== 'version' && isPolicy.value && !form.policy ? 'la política' : '',
        mode !== 'version' && !form.title.trim() ? 'el título' : '', !form.version.trim() ? 'la versión' : '', !form.approved_on ? 'la fecha de aprobación' : '', !form.responsible ? 'el responsable' : '',
        mode !== 'correct' && !files.value.length ? 'el archivo' : '',
    ].filter(Boolean).join(', ');
}

async function save() {
    const lacks = missing();
    if (lacks) {
        messages.alert(`Falta ${lacks}.`);
        return;
    }
    const version = { version: form.version.trim(), approved_on: form.approved_on, is_change: form.is_change, changes: form.changes, responsible: form.responsible, ...(files.value.length ? { file: files.value[0] } : {}) };
    const data = { ...version, title: form.title, alternate_code: form.alternate_code, policy: isPolicy.value ? form.policy : null, ...(asksProcess ? { process: form.process } : {}) };
    const answer = mode === 'create' || !current ? await send(store(), { ...data, type: form.type }) : await (mode === 'version' ? send(add_version(current.code), version) : send(update(current.code), data));
    if (answer) {
        emit('written', answer);
    }
}
</script>

<template>
    <Modal :model-value="true" size="lg" :title="current ? `${TITLES[mode]}: ${current.code}` : TITLES[mode]" @update:model-value="!$event && emit('close')">
        <div class="flex flex-col gap-3">
            <UiFormGrid :columns="3">
                <template v-if="mode !== 'version'">
                    <UiSelect
                        v-if="asksProcess"
                        id="qd-process"
                        class="ui-span-2"
                        label="Proceso"
                        placeholder="Escoja"
                        :required="mode === 'create'"
                        :options="processOptions"
                        :model-value="form.process ?? ''"
                        @update:model-value="form.process = choice($event)"
                    ></UiSelect>
                    <UiSelect
                        v-if="mode === 'create'"
                        id="qd-type"
                        label="Tipo"
                        placeholder="Escoja"
                        required
                        :options="typeOptions"
                        :model-value="form.type ?? ''"
                        @update:model-value="form.type = choice($event)"
                    ></UiSelect>
                    <UiSelect
                        v-if="isPolicy"
                        id="qd-policy"
                        class="ui-span-full"
                        label="Política"
                        placeholder="Escoja"
                        required
                        :options="policyOptions"
                        :model-value="form.policy ?? ''"
                        @update:model-value="form.policy = choice($event)"
                    ></UiSelect>
                    <UiInput id="qd-title" v-model="form.title" class="ui-span-2" label="Título" required maxlength="200"></UiInput>
                    <UiInput id="qd-alternate" v-model="form.alternate_code" label="Código alterno" maxlength="50"></UiInput>
                </template>
                <UiInput id="qd-version" v-model="form.version" label="Versión" required maxlength="8" placeholder="1.0"></UiInput>
                <div class="flex flex-col gap-1">
                    <label class="text-note font-semibold text-copy" for="qd-approved">Fecha de aprobación<span class="text-danger-text"> *</span></label>
                    <DateField id="qd-approved" v-model="form.approved_on"></DateField>
                </div>
                <UiSegmented v-model="form.is_change" label="¿Es una mejora o cambio?" :options="changeOptions"></UiSegmented>
                <IaPersonField v-model="form.responsible" v-model:name="responsibleName" label="Responsable" required :url="employees().url"></IaPersonField>
                <UiTextarea id="qd-changes" v-model="form.changes" class="ui-span-full" label="Qué cambió" :rows="2" :max="10000"></UiTextarea>
            </UiFormGrid>
            <UiAlert v-if="mode === 'correct'" tone="info">El archivo solo se reemplaza si elige otro. Si el documento cambió, agregue una versión nueva: así queda el historial.</UiAlert>
            <IaFilePicker v-model="files" :max-uploads="1"></IaFilePicker>
        </div>
        <template #footer>
            <UiButton variant="primary" icon="save" label="Guardar" :disabled="busy" @click="save"></UiButton>
        </template>
    </Modal>
</template>
