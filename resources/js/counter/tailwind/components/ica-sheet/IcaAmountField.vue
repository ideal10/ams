<script setup lang="ts">
import { computed } from 'vue';
import { formatFloat } from '@/counter/formatting';

const props = defineProps<{
    id?: string;
    label: string;
    editable: boolean;
    /** What the engine worked out for this line, as a decimal string. */
    shown?: string;
    invalid?: boolean;
}>();

const model = defineModel<string | null | undefined>();

const formatted = computed(() => formatFloat(Number(props.shown ?? 0)));
const placeholder = computed(() => (props.shown !== undefined && Number(props.shown) !== 0 ? formatted.value : '0,00'));
</script>

<template>
    <input
        v-if="editable"
        :id
        v-model="model"
        type="number"
        min="0"
        step="any"
        inputmode="decimal"
        class="ica-field"
        :class="{ 'ica-field--invalid': invalid }"
        :aria-label="label"
        :aria-invalid="invalid || undefined"
        :placeholder
    >
    <output v-else :id class="ica-field ica-field--readonly" :aria-label="label">{{ formatted }}</output>
</template>
