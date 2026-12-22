<script setup lang="ts">
/**
 * A tenant feature's on/off switch (Tenants, Funcionalidades): emerald when
 * on, amber while the change is not saved yet, dashed and locked when the
 * feature is forced off for everyone.
 */
const props = defineProps<{ on: boolean; label: string; pending?: boolean; locked?: boolean; disabled?: boolean }>();
defineEmits<{ toggle: [] }>();
</script>

<template>
    <button
        type="button"
        role="switch"
        :aria-checked="props.on && !props.locked ? 'true' : 'false'"
        :aria-label="label"
        :title="label"
        :disabled="locked || disabled"
        :class="[
            'relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition focus:outline-none focus-visible:ring-4 focus-visible:ring-emerald-200 disabled:cursor-not-allowed',
            locked ? 'border border-dashed border-slate-400 bg-slate-200' : pending ? 'bg-amber-500' : on ? 'bg-emerald-600' : 'bg-slate-300',
            disabled && !locked ? 'opacity-60' : '',
        ]"
        @click="$emit('toggle')"
    >
        <span :class="['inline-block h-[18px] w-[18px] rounded-full bg-white shadow transition-transform', on && !locked ? 'translate-x-[23px]' : 'translate-x-[3px]']"></span>
    </button>
</template>
