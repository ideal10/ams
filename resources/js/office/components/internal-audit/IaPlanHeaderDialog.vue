<script setup lang="ts">
import { UiAlert, UiButton, UiDateInput, UiFormGrid, UiInput, UiModal, UiSelect } from '@ideal10/stylebook';
import { computed, reactive } from 'vue';
import IaPersonField from '@/office/components/internal-audit/IaPersonField.vue';
import type { ImprovementPlanDetail } from '@/office/types/internalAudit';

/** The header of a plan that did not come from an internal audit. */
const props = defineProps<{ plan: ImprovementPlanDetail | null; sources: Record<string, string>; today: string; busy: boolean }>();
defineEmits<{ save: [data: Record<string, unknown>]; close: [] }>();

const form = reactive({
    source: props.plan?.source ?? 'comptroller', source_reference: props.plan?.source_reference ?? '', unit_name: props.plan?.unit_name ?? '', responsible: props.plan?.responsible_identification ?? '',
    delegate: props.plan?.delegate_identification ?? '', formulated_on: props.plan?.formulated_on ?? props.today,
});
const names = reactive({ responsible: props.plan?.responsible_name ?? '', delegate: props.plan?.delegate_name ?? '' });
const sourceOptions = computed(() => Object.entries(props.sources).filter(([value]) => value !== 'internal_audit').map(([value, label]) => ({ value, label })));
</script>

<template>
    <UiModal :model-value="true" size="xl" :title="plan ? `Plan ${plan.number}` : 'Nuevo plan de mejoramiento'" @close="$emit('close')">
        <div class="flex flex-col gap-gap">
            <UiAlert v-if="!plan" tone="info" message="El plan de una auditoría interna lo crea la unidad auditada, desde Mis Auditorías."></UiAlert>
            <UiFormGrid :columns="3">
                <UiSelect id="plan-source" v-model="form.source" label="Fuente" :options="sourceOptions" required></UiSelect>
                <UiInput id="plan-reference" v-model="form.source_reference" class="ui-span-2" label="Informe" :maxlength="200" required></UiInput>
                <UiInput id="plan-unit" v-model="form.unit_name" class="ui-span-2" label="Proceso o unidad" :maxlength="200" required></UiInput>
                <UiDateInput id="plan-date" v-model="form.formulated_on" label="Fecha de formulación" :max="today" required></UiDateInput>
                <IaPersonField v-model="form.responsible" v-model:name="names.responsible" class="ui-span-full" label="Responsable" required></IaPersonField>
                <IaPersonField v-model="form.delegate" v-model:name="names.delegate" class="ui-span-full" label="Delegado" empty="Quien más puede escribirlo; opcional"></IaPersonField>
            </UiFormGrid>
        </div>
        <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="$emit('save', { ...form })"></UiButton></template>
    </UiModal>
</template>
