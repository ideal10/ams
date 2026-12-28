<script setup lang="ts">
import { UiCheckbox } from '@ideal10/stylebook';

defineProps<{
    id?: string;
    label: string;
    modelValue?: boolean;
    error?: string;
    disabled?: boolean;
}>();

defineEmits<{ 'update:modelValue': [value: boolean] }>();
</script>

<template>
    <div>
        <UiCheckbox
            :id="id"
            :label="label"
            :model-value="modelValue ?? false"
            :disabled="disabled"
            @update:model-value="$emit('update:modelValue', $event)"
        ></UiCheckbox>

        <p v-if="error" class="mt-0.5 text-note text-danger-text" role="alert">{{ error }}</p>
    </div>
</template>
