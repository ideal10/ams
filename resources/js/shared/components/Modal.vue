<script setup lang="ts">
import { computed } from 'vue';
import { UiModal } from '@ideal10/stylebook';

/**
 * A window over the page (the stylebook's `UiModal`): Escape and a click
 * outside close it, Tab stays inside and the page behind does not scroll.
 * `v-model` opens and closes it. The `subtitle` slot goes under the title,
 * `toolbar` (filters, search) above the body and `footer` holds the buttons.
 */
const props = withDefaults(defineProps<{
    modelValue: boolean;
    title?: string;
    /** `wide` suits browsing results (the same as `xl`); `full` takes the whole screen. */
    size?: 'sm' | 'md' | 'lg' | 'xl' | 'wide' | 'full';
    /** Only the buttons of the window close it. */
    persistent?: boolean;
}>(), {
    size: 'md',
});

const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();

const uiSize = computed(() => (props.size === 'wide' ? 'xl' : props.size));
</script>

<template>
    <UiModal
        :model-value="modelValue"
        :title="title"
        :aria-label="title"
        :size="uiSize"
        :persistent="persistent"
        @update:model-value="emit('update:modelValue', $event)"
    >
        <template v-if="$slots.subtitle" #title>
            {{ title }}
            <span class="mt-0.5 block text-note font-normal text-muted"><slot name="subtitle"></slot></span>
        </template>

        <div v-if="$slots.toolbar" class="-mx-4 -mt-3 mb-1 border-b border-line bg-sunken px-4 py-2">
            <slot name="toolbar"></slot>
        </div>

        <slot></slot>

        <template v-if="$slots.footer" #footer>
            <slot name="footer"></slot>
        </template>
    </UiModal>
</template>
