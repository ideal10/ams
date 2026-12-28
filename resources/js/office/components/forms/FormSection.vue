<script setup lang="ts">
import { UiFormGrid, UiPanel } from '@ideal10/stylebook';

/** A titled card with a grid of `FormField`s, `cols` columns wide (they stack on narrow screens). */
withDefaults(defineProps<{
    title?: string;
    cols?: number;
}>(), {
    cols: 3,
});
</script>

<template>
    <UiPanel :title="title">
        <UiFormGrid :columns="cols">
            <slot></slot>
        </UiFormGrid>
    </UiPanel>
</template>
