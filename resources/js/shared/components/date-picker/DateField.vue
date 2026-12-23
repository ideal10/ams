<script setup lang="ts">
import { UiDateInput } from '@ideal10/stylebook';

/**
 * A date written as dd/mm/aaaa in any browser, or chosen in the calendar its
 * icon (or Alt and the down arrow) opens: the stylebook's `UiDateInput`
 * without its label (the page draws it, as `DmField` or `FormField`). The
 * model is `YYYY-MM-DD`, or empty while there is no whole date. What is left
 * half written is said, not lost.
 */
defineProps<{ id: string; min?: string; max?: string; disabled?: boolean; readonly?: boolean }>();

const model = defineModel<string | null>({ default: '' });
const emit = defineEmits<{ change: [iso: string] }>();

function update(iso: string): void {
    if (iso !== (model.value ?? '')) {
        model.value = iso;
        emit('change', iso);
    }
}
</script>

<template>
    <UiDateInput
        :id="id"
        :model-value="model ?? ''"
        :min="min"
        :max="max"
        :disabled="disabled"
        :readonly="readonly"
        @update:model-value="update"
    ></UiDateInput>
</template>
