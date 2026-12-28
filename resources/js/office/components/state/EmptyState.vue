<script setup lang="ts">
import { UiEmpty } from '@ideal10/stylebook';
import { stylebookIcon } from '@/shared/stylebookIcon';

/** Nothing here yet, and what to do about it (`action` slot). */
defineProps<{
    title: string;
    message?: string;
    /** A stylebook icon name; Bootstrap Icons names are translated. `inbox` by default. */
    icon?: string;
}>();
</script>

<template>
    <UiEmpty :title="title" :text="message" :icon="stylebookIcon(icon, 'inbox')">
        <template v-if="$slots.action" #actions>
            <slot name="action"></slot>
        </template>
    </UiEmpty>
</template>
