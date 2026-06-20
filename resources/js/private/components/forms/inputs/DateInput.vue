<script setup lang="ts">
withDefaults(defineProps<{
    id?: string;
    modelValue?: string | null;
    error?: string;
    disabled?: boolean;
    readonly?: boolean;
    min?: string;
    max?: string;
}>(), {
    modelValue: null,
});

defineEmits<{ 'update:modelValue': [value: string | null] }>();
</script>

<template>
    <input
        :id="id"
        type="date"
        :class="['form-control', 'form-control-sm', error ? 'is-invalid' : '']"
        :value="modelValue ?? ''"
        :disabled="disabled"
        :readonly="readonly"
        :min="min"
        :max="max"
        @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value || null)"
    >
</template>
