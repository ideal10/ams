<script setup lang="ts">
withDefaults(defineProps<{
    id?: string;
    modelValue?: number | null;
    placeholder?: string;
    error?: string;
    disabled?: boolean;
    readonly?: boolean;
    min?: number;
    max?: number;
    step?: number;
}>(), {
    modelValue: null,
});

defineEmits<{ 'update:modelValue': [value: number | null] }>();
</script>

<template>
    <input
        :id="id"
        type="number"
        :class="['form-control', 'form-control-sm', error ? 'is-invalid' : '']"
        :value="modelValue ?? ''"
        :placeholder="placeholder"
        :disabled="disabled"
        :readonly="readonly"
        :min="min"
        :max="max"
        :step="step"
        @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value !== '' ? Number(($event.target as HTMLInputElement).value) : null)"
    >
</template>
