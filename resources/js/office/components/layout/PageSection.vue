<script setup lang="ts">
import { UiPanel } from '@ideal10/stylebook';

/** A part of a page in its own white card, with an optional title. `padded: false` lets a table reach the edges of the card. */
defineProps<{
    title?: string;
    padded?: boolean;
}>();
</script>

<template>
    <UiPanel :title="title" :flush="padded === false">
        <slot></slot>
    </UiPanel>
</template>
