<script setup lang="ts">
import { UiDetails, UiPanel } from '@ideal10/stylebook';

/** The top of a record: who it is (slot `heading`), its data and the buttons for what can be done with it (default slot). */
defineProps<{ items: { label: string; value: string | number }[] }>();
</script>

<template>
    <UiPanel>
        <div class="flex flex-col gap-gap">
            <div class="flex flex-wrap items-center gap-gap"><slot name="heading"></slot></div>
            <UiDetails :items="items"></UiDetails>
            <div v-if="$slots.default" class="flex flex-wrap items-center gap-gap"><slot></slot></div>
        </div>
    </UiPanel>
</template>
