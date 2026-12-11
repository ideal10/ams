<script setup lang="ts">
/**
 * A button of the page action bar (`#actions` slot), styled like the default
 * `ActionButtons` set. Use it, or `ActionBarLink`, for every custom action
 * placed next to them so the whole bar looks the same.
 */
withDefaults(defineProps<{
    label: string;
    /** Bootstrap Icons name, e.g. `bi-arrow-repeat`. */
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
    <button
        :type="type"
        class="btn btn-action"
        :disabled="disabled || loading"
        @click="$emit('click', $event)"
    >
        <span v-if="loading" class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
        <span>{{ label }}</span>
        <i v-if="icon" :class="['bi', icon]" aria-hidden="true"></i>
    </button>
</template>
