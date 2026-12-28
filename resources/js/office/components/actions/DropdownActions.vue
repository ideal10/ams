<script setup lang="ts">
import { UiDropdown } from '@ideal10/stylebook';
import { stylebookIcon } from '@/shared/stylebookIcon';

/**
 * A button that opens a menu. The menu entries go in the default slot as
 * `<button type="button" class="ui-menu__item">` or links with that class;
 * pages that can describe them as data use `UiDropdown` and its `items`.
 */
withDefaults(defineProps<{
    label?: string;
    icon?: string;
    size?: 'sm' | 'md';
    align?: 'start' | 'end';
}>(), {
    label: 'Acciones',
    size: 'sm',
    align: 'end',
});
</script>

<template>
    <UiDropdown :label="label" :icon="stylebookIcon(icon)" :size="size" :align="align">
        <template #default="{ close }">
            <div @click="close">
                <slot></slot>
            </div>
        </template>
    </UiDropdown>
</template>
