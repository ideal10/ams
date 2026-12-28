<script setup lang="ts">
import { computed, nextTick } from 'vue';
import { formatFloat } from '@/counter/formatting';

const props = defineProps<{
    id?: string;
    label: string;
    editable: boolean;
    /** What the engine worked out for this line, as a decimal string. */
    shown?: string;
    invalid?: boolean;
}>();

/** The raw digits (whole pesos), as the server takes them. */
const model = defineModel<string | null | undefined>();


const formatted = computed(() => formatFloat(Number(props.shown ?? 0)));
const placeholder = computed(() => (props.shown !== undefined && Number(props.shown) !== 0 ? formatted.value : '0,00'));

/** Groups of three digits with dots (es-CO): 120000000 becomes 120.000.000. */
function group(digits: string): string {
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

// A saved draft holds "5000000.00"; the field takes whole pesos.
const display = computed(() => group(String(model.value ?? '').split('.')[0].replace(/\D/g, '')));

function onInput(event: Event): void {
    const field = event.target as HTMLInputElement;
    const caret = field.selectionStart ?? field.value.length;
    const digitsBeforeCaret = field.value.slice(0, caret).replace(/\D/g, '').length;
    const digits = field.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');

    model.value = digits;
    field.value = group(digits);

    // Put the caret back after the same digit, wherever the dots moved.
    nextTick(() => {
        let seen = 0;
        let position = 0;

        while (position < field.value.length && seen < digitsBeforeCaret) {
            if (/\d/.test(field.value[position])) {
                seen++;
            }

            position++;
        }

        field.setSelectionRange(position, position);
    });
}
</script>

<template>
    <input
        v-if="editable"
        :id
        type="text"
        inputmode="numeric"
        autocomplete="off"
        class="ica-field"
        :class="{ 'ica-field--invalid': invalid }"
        :value="display"
        :aria-label="label"
        :aria-invalid="invalid || undefined"
        :placeholder
        @input="onInput"
    >
    <output v-else :id class="ica-field ica-field--readonly" :aria-label="label">{{ formatted }}</output>
</template>
