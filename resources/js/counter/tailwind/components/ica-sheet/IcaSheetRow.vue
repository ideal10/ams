<script setup lang="ts">
import type { IcaRowTone } from './layout';

defineProps<{
    /** The printed row number. */
    number: number | string;
    label: string;
    hint?: string;
    tone?: IcaRowTone;
    error?: string;
}>();
</script>

<template>
    <div class="ica-row" :class="`ica-row--${tone ?? 'plain'}`">
        <div class="ica-row__no">{{ number }}</div>
        <div class="ica-row__body" :class="{ 'ica-row__body--wide': !$slots.default }">
            <div class="ica-row__label">
                <span>{{ label }}</span>
                <span v-if="hint" class="ica-row__hint">{{ hint }}</span>
                <slot name="label" />
            </div>
            <div v-if="$slots.default" class="ica-row__value">
                <slot />
                <div v-if="error" class="ica-row__error" role="alert">{{ error }}</div>
            </div>
        </div>
    </div>
</template>
