<script setup lang="ts">
withDefaults(defineProps<{
    id?: string;
    modelValue?: string | null;
    placeholder?: string;
    error?: string;
    disabled?: boolean;
    readonly?: boolean;
}>(), {
    modelValue: null,
});

defineEmits<{ 'update:modelValue': [value: string | null] }>();
</script>

<template>
    <input
        :id="id"
        type="text"
        :class="['form-control', 'form-control-sm', error ? 'is-invalid' : '']"
        :value="modelValue ?? ''"
        :placeholder="placeholder"
        :disabled="disabled"
        :readonly="readonly"
        @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value || null)"
    >
</template>
