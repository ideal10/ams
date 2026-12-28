<script setup lang="ts">
import { computed } from 'vue';
import { UiButton } from '@ideal10/stylebook';
import { stylebookIcon } from '@/shared/stylebookIcon';

/**
 * A small button inside the page (not the action bar: that is
 * `ActionBarButton`). The Bootstrap-named variants are kept and drawn as the
 * stylebook's: `outline-secondary` is the plain one, `outline-danger` the
 * red outline.
 */
const props = withDefaults(defineProps<{
    label: string;
    /** A stylebook icon name; Bootstrap Icons names (`bi-x-circle`) are translated. */
    icon?: string;
    variant?: 'primary' | 'secondary' | 'danger' | 'success' | 'warning' | 'outline-secondary' | 'outline-danger';
    size?: 'sm' | 'md';
    disabled?: boolean;
    loading?: boolean;
    type?: 'button' | 'submit';
}>(), {
    variant: 'outline-secondary',
    size: 'sm',
    type: 'button',
});

defineEmits<{ click: [] }>();

const uiVariants = {
    'primary': 'primary',
    'secondary': 'secondary',
    'danger': 'danger',
    'success': 'soft',
    'warning': 'warning',
    'outline-secondary': 'outline',
    'outline-danger': 'danger-outline',
} as const;

const uiVariant = computed(() => uiVariants[props.variant]);
</script>

<template>
    <UiButton
        :type="type"
        :variant="uiVariant"
        :size="size"
        :label="label"
        :icon="stylebookIcon(icon)"
        :disabled="disabled"
        :loading="loading"
        @click="$emit('click')"
    ></UiButton>
</template>
