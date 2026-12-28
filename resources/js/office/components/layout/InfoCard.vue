<script setup lang="ts">
import { UiPanel } from '@ideal10/stylebook';
import { stylebookIcon } from '@/shared/stylebookIcon';

/** A card with a title and an icon (a stylebook name, or a Bootstrap Icons one that is translated); `actions` go in its header and `header` under it. */
defineProps<{ title?: string; icon?: string }>();
</script>

<template>
    <UiPanel class="h-full" :title="title" :icon="stylebookIcon(icon)">
        <template v-if="$slots.actions" #actions>
            <slot name="actions"></slot>
        </template>

        <slot name="header"></slot>
        <slot></slot>
    </UiPanel>
</template>
