<script setup lang="ts">
import { UiButton, UiDateInput, UiFormGrid, UiInput, UiModal, UiSelect, UiTextarea } from '@ideal10/stylebook';
import { computed, reactive } from 'vue';
import type { AuditOptions, AuditRisk, AuditTest, Auditor } from '@/office/types/internalAudit';

/** A test of the work programme. */
const props = defineProps<{ test: AuditTest | null; risks: AuditRisk[]; members: Auditor[]; options: AuditOptions; busy: boolean }>();
defineEmits<{ save: [data: Record<string, unknown>]; close: [] }>();

const form = reactive({
    risk: props.test?.risk ?? '', kind: props.test?.kind ?? 'substantive', name: props.test?.name ?? '', criterion: props.test?.criterion ?? '', procedure: props.test?.procedure ?? '',
    sampling: props.test?.sampling ?? 'all', population: props.test?.population ?? '', sample: props.test?.sample ?? '', sampling_reason: props.test?.sampling_reason ?? '',
    assigned_to: props.test?.assigned_to ?? props.members[0]?.id ?? '', due_on: props.test?.due_on ?? '',
});
/** The operation is only tested in a control that is designed well enough. */
const isTestable = computed(() => props.risks.find(({ id }) => id === form.risk)?.is_testable ?? false);

const riskOptions = computed(() => props.risks.map((risk) => ({ value: risk.id, label: `${risk.number}. ${risk.description}` })));
const kindOptions = computed(() => Object.entries(props.options.testKinds).map(([value, label]) => ({ value, label, disabled: value === 'operation' && !isTestable.value })));
const samplingOptions = computed(() => Object.entries(props.options.samplings).map(([value, label]) => ({ value, label })));
const memberOptions = computed(() => props.members.map((member) => ({ value: member.id, label: member.name })));

function chooseRisk() {
    form.kind = isTestable.value ? 'operation' : 'substantive';
}
</script>

<template>
    <UiModal :model-value="true" size="xl" :title="test ? `Prueba ${test.number}` : 'Nueva prueba'" @close="$emit('close')">
        <UiFormGrid :columns="3">
            <UiSelect id="test-risk" v-model="form.risk" class="ui-span-2" label="Riesgo" placeholder="Ninguno" :options="riskOptions" @update:model-value="chooseRisk"></UiSelect>
            <UiSelect id="test-kind" v-model="form.kind" label="Tipo" :options="kindOptions" required></UiSelect>
            <UiInput id="test-name" v-model="form.name" class="ui-span-full" label="Prueba" :maxlength="300" required></UiInput>
            <UiInput id="test-criterion" v-model="form.criterion" class="ui-span-full" label="Criterio" hint="norma o procedimiento con que se compara" :maxlength="1000" required></UiInput>
            <UiTextarea id="test-procedure" v-model="form.procedure" class="ui-span-full" label="Procedimiento" :rows="4" maxlength="5000" required></UiTextarea>
            <UiSelect id="test-sampling" v-model="form.sampling" label="Muestreo" :options="samplingOptions" required></UiSelect>
            <UiInput id="test-population" v-model="form.population" label="Población" :maxlength="300" :required="form.sampling !== 'all'"></UiInput>
            <template v-if="form.sampling !== 'all'">
                <UiInput id="test-sample" v-model="form.sample" label="Muestra" :maxlength="300" required></UiInput>
                <UiInput id="test-reason" v-model="form.sampling_reason" class="ui-span-full" label="Por qué esa muestra" :maxlength="500" required></UiInput>
            </template>
            <UiSelect id="test-auditor" v-model="form.assigned_to" label="Auditor" :options="memberOptions" required></UiSelect>
            <UiDateInput id="test-due" v-model="form.due_on" label="Fecha límite"></UiDateInput>
        </UiFormGrid>
        <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="$emit('save', { ...form, risk: form.risk || null, due_on: form.due_on || null })"></UiButton></template>
    </UiModal>
</template>
