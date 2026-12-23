<script setup lang="ts">
import { UiAlert, UiButton, UiFormGrid, UiModal, UiSelect, UiTextarea } from '@ideal10/stylebook';
import { computed, reactive } from 'vue';
import type { AuditRisk, ControlAttribute } from '@/office/types/internalAudit';

/** A risk and the design of its control, rated while it is chosen. */
const props = defineProps<{ risk: AuditRisk | null; attributes: ControlAttribute[]; threshold: number; busy: boolean }>();
defineEmits<{ save: [data: Record<string, unknown>]; close: [] }>();

const LEVELS = ['Muy baja', 'Baja', 'Media', 'Alta', 'Muy alta'];
const form = reactive({
    description: props.risk?.description ?? '', probability: props.risk?.probability ?? 3, impact: props.risk?.impact ?? 3, control: props.risk?.control ?? '',
    design: Object.fromEntries(props.attributes.map(({ key }) => [key, props.risk?.design[key] ?? ''])) as Record<string, string>,
});
const levelOptions = LEVELS.map((name, index) => ({ value: index + 1, label: `${index + 1} · ${name}` }));
const rating = computed(() => props.attributes.reduce((total, { key, options }) => total + (options.find((option) => option.key === form.design[key])?.points ?? 0), 0));
</script>

<template>
    <UiModal :model-value="true" size="xl" :title="risk ? `Riesgo ${risk.number}` : 'Nuevo riesgo'" @close="$emit('close')">
        <div class="flex flex-col gap-gap">
            <UiFormGrid :columns="3">
                <UiTextarea id="risk-description" v-model="form.description" class="ui-span-full" label="Riesgo" :rows="2" maxlength="1000" required></UiTextarea>
                <UiSelect id="risk-probability" v-model="form.probability" label="Probabilidad" :options="levelOptions" required></UiSelect>
                <UiSelect id="risk-impact" v-model="form.impact" label="Impacto" :options="levelOptions" required></UiSelect>
                <UiTextarea id="risk-control" v-model="form.control" class="ui-span-full" label="Control" hint="vacío si no hay" :rows="2" maxlength="1000"></UiTextarea>
                <template v-if="form.control.trim()">
                    <UiSelect
                        v-for="attribute in attributes"
                        :id="`design-${attribute.key}`"
                        :key="attribute.key"
                        v-model="form.design[attribute.key]"
                        :label="attribute.label"
                        placeholder="Escoja una"
                        :options="attribute.options.map((option) => ({ value: option.key, label: `${option.label} (${option.points})` }))"
                        required
                    ></UiSelect>
                </template>
            </UiFormGrid>
            <UiAlert v-if="form.control.trim()" tone="info" :message="`Diseño: ${rating} de 100. ${rating >= threshold ? 'Se prueba su eficacia operativa.' : `Con menos de ${threshold} se hacen pruebas sustantivas.`}`"></UiAlert>
        </div>
        <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="$emit('save', { ...form })"></UiButton></template>
    </UiModal>
</template>
