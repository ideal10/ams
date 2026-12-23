<script setup lang="ts">
import { UiField } from '@ideal10/stylebook';

/** A labelled field; the control goes in the slot with the same `id`. Its size is its width in a row of filters, or its columns in a grid. */
defineProps<{ id?: string; label?: string; hint?: string; required?: boolean; size?: 'md' | 'lg' | 'xl' | 'double' | 'full' | 'action' }>();

const SIZES = { md: 'w-40', lg: 'w-56', xl: 'w-80', double: 'ui-span-2', full: 'ui-span-full', action: 'w-auto' };
</script>

<template>
    <UiField :for="id" :label="label" :hint="hint" :required="required" :group="!id" :class="size ? SIZES[size] : ''"><slot></slot></UiField>
</template>
