<script setup lang="ts">
import { UiEmpty } from '@ideal10/stylebook';

/** A block that says something went well, with what to do next (`action` slot). */
withDefaults(defineProps<{
    title?: string;
    message?: string;
}>(), {
    title: 'Operación exitosa',
});
</script>

<template>
    <div class="ui-tone-success rounded-panel border border-success-line bg-success-soft">
        <UiEmpty :title="title" :text="message" icon="success">
            <template v-if="$slots.action" #actions>
                <slot name="action"></slot>
            </template>
        </UiEmpty>
    </div>
</template>
