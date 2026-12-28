<script setup lang="ts">
import { UiEmpty } from '@ideal10/stylebook';

/** A block that replaces what could not be loaded, with what to do about it (`action` slot). */
withDefaults(defineProps<{
    title?: string;
    message?: string;
}>(), {
    title: 'Ocurrió un error',
});
</script>

<template>
    <div class="ui-tone-danger rounded-panel border border-danger-line bg-danger-soft">
        <UiEmpty :title="title" :text="message" icon="error">
            <template v-if="$slots.action" #actions>
                <slot name="action"></slot>
            </template>
        </UiEmpty>
    </div>
</template>
