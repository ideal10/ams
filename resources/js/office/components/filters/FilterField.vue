<script setup lang="ts">
import { UiInput } from '@ideal10/stylebook';

type FilterValue = string | number | null | undefined;

/** One filter of a listing (a labelled input); an empty value is reported as `undefined` so it leaves the query string. */
withDefaults(defineProps<{
    id: string;
    label: string;
    modelValue?: FilterValue;
    type?: 'date' | 'number' | 'search' | 'text';
    placeholder?: string;
}>(), {
    modelValue: undefined,
    type: 'text',
    placeholder: undefined,
});

defineEmits<{
    'update:modelValue': [value: FilterValue];
}>();
</script>

<template>
    <UiInput
        :id="id"
        :label="label"
        :type="type"
        :model-value="modelValue ?? ''"
        :placeholder="placeholder"
        class="w-full sm:w-56"
        @update:model-value="$emit('update:modelValue', $event === '' ? undefined : $event)"
    ></UiInput>
</template>
