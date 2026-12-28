<script setup lang="ts">
import { UiButton } from '@ideal10/stylebook';
import { stylebookIcon } from '@/shared/stylebookIcon';

/**
 * A button of the page action bar (`#actions` slot), the same as the ones of
 * `ActionButtons`. Use it, or `ActionBarLink`, for every custom action placed
 * next to them so the whole bar looks the same.
 */
withDefaults(defineProps<{
    label: string;
    /** A stylebook icon name (`refresh`, `pdf`...); Bootstrap Icons names (`bi-arrow-repeat`) are translated. */
    icon?: string;
    type?: 'button' | 'submit';
    disabled?: boolean;
    loading?: boolean;
}>(), {
    type: 'button',
});

defineEmits<{ click: [event: MouseEvent] }>();
</script>

<template>
    <UiButton
        :type="type"
        :label="label"
        :icon-end="stylebookIcon(icon)"
        :disabled="disabled"
        :loading="loading"
        @click="$emit('click', $event)"
    ></UiButton>
</template>
