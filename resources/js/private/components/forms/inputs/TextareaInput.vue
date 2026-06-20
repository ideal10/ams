<script setup lang="ts">
withDefaults(defineProps<{
    id?: string;
    modelValue?: string | null;
    placeholder?: string;
    error?: string;
    disabled?: boolean;
    readonly?: boolean;
    rows?: number;
}>(), {
    modelValue: null,
    rows: 3,
});

defineEmits<{ 'update:modelValue': [value: string | null] }>();
</script>

<template>
    <textarea
        :id="id"
        :class="['form-control', 'form-control-sm', error ? 'is-invalid' : '']"
        :placeholder="placeholder"
        :disabled="disabled"
        :readonly="readonly"
        :rows="rows"
        @input="$emit('update:modelValue', ($event.target as HTMLTextAreaElement).value || null)"
    >{{ modelValue ?? '' }}</textarea>
</template>
