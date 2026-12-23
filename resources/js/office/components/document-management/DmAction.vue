<script setup lang="ts">
import { computed } from 'vue';
import { UiButton } from '@ideal10/stylebook';

/** The stylebook's name for each icon the document management screens ask for. */
const ICONS: Record<string, string> = {
    'approve': 'check',
    'delete': 'trash',
    'unlock': 'lock',
    'lend': 'arrow-right',
    'label': 'badge',
    'void': 'ban',
    'view': 'eye',
    'comment': 'info',
    'deposit': 'building',
    'shelf': 'box',
    'tier': 'grid',
    'expand': 'chevron-right',
    'expand-all': 'chevron-down',
    'collapse-all': 'chevron-up',
    'remove': 'close',
};

/** A button of the row of actions. With `href` it is a link; `external`, one the browser opens in another tab. */
const props = withDefaults(defineProps<{
    label?: string;
    icon?: string;
    kind?: 'normal' | 'primary' | 'danger';
    href?: string;
    external?: boolean;
    disabled?: boolean;
    /** Only the icon; `title` says what it does. */
    iconOnly?: boolean;
    title?: string;
}>(), { label: '', icon: undefined, kind: 'normal', href: undefined, title: undefined });

defineEmits<{ click: [event: MouseEvent] }>();

const variant = computed(() => ({ normal: 'outline', primary: 'primary', danger: 'danger-outline' } as const)[props.kind]);
const iconName = computed(() => (props.icon ? ICONS[props.icon] ?? props.icon : ''));
</script>

<template>
    <UiButton
        size="sm"
        :variant="variant"
        :icon="iconName"
        :icon-only="iconOnly"
        :title="title"
        :label="iconOnly ? title : undefined"
        :href="href"
        :target="external ? '_blank' : undefined"
        :disabled="disabled"
        @click="$emit('click', $event)"
    ><slot>{{ label }}</slot></UiButton>
</template>
