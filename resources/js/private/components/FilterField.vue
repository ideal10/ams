<script setup lang="ts">
// Canonical location: @/private/components/filters/FilterField — pages will migrate imports in Phase 9.
type FilterValue = string | number | null | undefined;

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
    <div class="col-12 col-sm-auto">
        <label class="form-label form-label-sm mb-1" :for="id">{{ label }}</label>
        <input
            :id="id"
            class="form-control form-control-sm"
            :type="type"
            :value="modelValue ?? ''"
            :placeholder="placeholder"
            @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value || undefined)"
        >
    </div>
</template>
