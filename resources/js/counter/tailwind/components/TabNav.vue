<script setup lang="ts">
type Tab = { key: string; label: string };

defineProps<{ tabs: Tab[] }>();
const model = defineModel<string>({ required: true });
</script>

<template>
    <div class="tw:mb-4 tw:flex tw:flex-wrap tw:gap-1 tw:border-b tw:border-slate-200" role="tablist">
        <button
            v-for="tab in tabs"
            :key="tab.key"
            type="button"
            role="tab"
            :aria-selected="model === tab.key"
            class="tw:-mb-px tw:border-b-2 tw:px-4 tw:py-2 tw:text-sm tw:font-semibold tw:transition-colors"
            :class="model === tab.key
                ? 'tw:border-emerald-600 tw:text-emerald-700'
                : 'tw:border-transparent tw:text-slate-500 tw:hover:text-slate-800'"
            @click="model = tab.key"
        >
            {{ tab.label }}
        </button>
    </div>
</template>
