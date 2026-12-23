<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import Modal from '@/shared/components/Modal.vue';
import { UiButton, UiDateInput, UiFormGrid, UiInput, UiSelect, UiTextarea } from '@ideal10/stylebook';
import IaPersonField from '@/office/components/internal-audit/IaPersonField.vue';
import type { ImprovementAction, ImprovementPlanDetail } from '@/office/types/internalAudit';

/** An action of a plan while it is formulated. */
const props = defineProps<{ plan: ImprovementPlanDetail; action: ImprovementAction | null; kinds: Record<string, string>; employeesUrl?: string; busy: boolean }>();
defineEmits<{ save: [data: Record<string, unknown>]; close: [] }>();

const { action } = props;
const form = reactive({
    finding: action?.finding ?? props.plan.findings.find(({ has_action: hasAction }) => !hasAction)?.id ?? props.plan.findings[0]?.id ?? null, finding_code: action?.finding_code ?? '', finding_description: action?.finding_description ?? '',
    risk: action?.risk ?? '', cause: action?.cause ?? '', kind: action?.kind ?? 'corrective', action: action?.action ?? '', goal: action?.goal ?? '', indicator: action?.indicator ?? '',
    responsible: action?.responsible_identification ?? props.plan.responsible_identification, starts_on: action?.starts_on ?? '', ends_on: action?.ends_on ?? '', long_term_reason: action?.long_term_reason ?? '',
});
const name = ref(action?.responsible_name ?? props.plan.responsible_name);
const finding = computed(() => props.plan.findings.find(({ id }) => id === form.finding));
/** Over 52 weeks it is explained. */
const isLong = computed(() => !!form.starts_on && !!form.ends_on && (Date.parse(form.ends_on) - Date.parse(form.starts_on)) / 86400000 > 364);
</script>

<template>
    <Modal :model-value="true" size="lg" :title="action ? `Acción ${action.number}` : 'Nueva acción'" @update:model-value="$emit('close')">
        <UiFormGrid :columns="3">
            <div v-if="plan.audit" class="ui-span-full flex flex-col gap-1">
                <UiSelect v-model="form.finding" label="Hallazgo" required :options="plan.findings.map((row) => ({ value: row.id, label: `${row.number}. ${row.title} (${row.criticality_label})` }))"></UiSelect>
                <p v-if="finding" class="m-0 text-note text-muted">Causa según Control Interno: {{ finding.cause }} Recomendación: {{ finding.recommendation }}</p>
            </div>
            <template v-else>
                <UiInput v-model="form.finding_code" label="Código del hallazgo" :maxlength="30"></UiInput>
                <UiTextarea v-model="form.finding_description" class="ui-span-full" label="Hallazgo" required :rows="2" :maxlength="5000"></UiTextarea>
            </template>
            <UiTextarea v-model="form.cause" class="ui-span-full" label="Causa raíz" hint="por qué pasa, no qué pasa" required :rows="2" :maxlength="5000"></UiTextarea>
            <UiInput v-model="form.risk" class="ui-span-full" label="Riesgo asociado" :maxlength="1000"></UiInput>
            <UiTextarea v-model="form.action" class="ui-span-full" label="Acción" required :rows="3" :maxlength="5000"></UiTextarea>
            <UiSelect v-model="form.kind" label="Tipo" required :options="Object.entries(kinds).map(([value, label]) => ({ value, label }))"></UiSelect>
            <UiDateInput v-model="form.starts_on" label="Inicio" required></UiDateInput>
            <UiDateInput v-model="form.ends_on" label="Fin" hint="hasta 52 semanas" required :min="form.starts_on || undefined"></UiDateInput>
            <UiInput v-if="isLong" v-model="form.long_term_reason" class="ui-span-full" label="Por qué dura más de 52 semanas" required :maxlength="1000"></UiInput>
            <UiInput v-model="form.goal" class="ui-span-full" label="Meta" hint="qué se entrega" required :maxlength="1000"></UiInput>
            <UiInput v-model="form.indicator" class="ui-span-full" label="Indicador" hint="cómo se mide" required :maxlength="1000"></UiInput>
            <div class="ui-span-full"><IaPersonField v-model="form.responsible" v-model:name="name" label="Responsable de la acción" :url="employeesUrl" required></IaPersonField></div>
        </UiFormGrid>
        <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="$emit('save', { ...form, long_term_reason: isLong ? form.long_term_reason : '' })"></UiButton></template>
    </Modal>
</template>
