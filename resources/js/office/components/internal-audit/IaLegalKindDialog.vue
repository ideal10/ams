<script setup lang="ts">
import { computed, reactive } from 'vue';
import { UiButton, UiFormGrid, UiInput, UiSelect } from '@ideal10/stylebook';
import Modal from '@/shared/components/Modal.vue';
import type { LegalReportKind } from '@/office/types/internalAudit';

/** A report of the catalog. */
const props = defineProps<{ kind: LegalReportKind | null; frequencies: Record<string, string>; busy: boolean }>();
defineEmits<{ save: [data: Record<string, unknown>]; close: [] }>();

const PERIODS: Record<LegalReportKind['frequency'], string[]> = {
    annual: ['Fecha límite'], semiannual: ['Julio a diciembre', 'Enero a junio'], quarterly: ['Octubre a diciembre', 'Enero a marzo', 'Abril a junio', 'Julio a septiembre'], occasional: [],
};
const { kind } = props;
const form = reactive({
    name: kind?.name ?? '', legal_basis: kind?.legal_basis ?? '', addressee: kind?.addressee ?? '', frequency: kind?.frequency ?? 'annual' as LegalReportKind['frequency'], due_days: [0, 1, 2, 3].map((index) => kind?.due_days[index] ?? ''),
    is_published: kind?.is_published ?? false, notes: kind?.notes ?? '', is_active: kind?.is_active ?? true,
});
const periods = computed(() => PERIODS[form.frequency]);
</script>

<template>
    <Modal :model-value="true" size="lg" :title="kind ? `Informe ${kind.number} del catálogo` : 'Nuevo informe del catálogo'" @update:model-value="$emit('close')">
        <UiFormGrid :columns="3">
            <UiInput v-model="form.name" class="ui-span-full" label="Informe" required :maxlength="200"></UiInput>
            <UiInput v-model="form.legal_basis" class="ui-span-full" label="Norma" :maxlength="300"></UiInput>
            <UiInput v-model="form.addressee" class="ui-span-full" label="Destinatario" :maxlength="200"></UiInput>
            <UiSelect v-model="form.frequency" label="Frecuencia" required :options="Object.entries(frequencies).map(([value, label]) => ({ value, label }))"></UiSelect>
            <UiSelect v-model="form.is_published" label="¿Se publica?" required :options="[{ value: true, label: 'Sí' }, { value: false, label: 'No' }]"></UiSelect>
            <UiSelect v-model="form.is_active" label="Estado" required :options="[{ value: true, label: 'Activo' }, { value: false, label: 'Inactivo' }]"></UiSelect>
            <UiInput v-for="(period, index) in periods" :key="period" v-model="form.due_days[index]" :label="period" hint="mes-día" :maxlength="5" placeholder="02-28"></UiInput>
            <p v-if="periods.length" class="ui-span-full m-0 text-note text-muted">Déjelo vacío si la fecha la fijan cada año. 03-V3 es el tercer viernes de marzo.</p>
            <UiInput v-model="form.notes" class="ui-span-full" label="Observaciones" :maxlength="500"></UiInput>
        </UiFormGrid>
        <template #footer><UiButton variant="primary" icon="check" label="Guardar" :disabled="busy" @click="$emit('save', { ...form, due_days: form.due_days.slice(0, periods.length) })"></UiButton></template>
    </Modal>
</template>
