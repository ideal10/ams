<script setup lang="ts">
import { UiField } from '@ideal10/stylebook';

/**
 * A labelled control of a form (the control goes in the default slot, with
 * the same `id`), with its error or hint. It is a cell of `FormSection`, or of
 * the stylebook's `UiFormGrid`; `span` is how many columns it takes.
 */
withDefaults(defineProps<{
    id: string;
    label: string;
    error?: string;
    hint?: string;
    required?: boolean;
    span?: number;
}>(), {
    span: 1,
});
</script>

<template>
    <UiField
        :for="id"
        :label="label"
        :error="error"
        :hint="hint"
        :required="required"
        :class="span > 1 ? `ui-span-${Math.min(span, 4)}` : ''"
    >
        <slot></slot>
    </UiField>
</template>
