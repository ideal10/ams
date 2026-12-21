<script setup lang="ts">
defineProps<{
    id: string;
    label: string;
    helpText?: string;
    icon?: string;
    large?: boolean;
}>();

const model = defineModel<string | null | undefined>();
</script>

<template>
    <div>
        <label class="ct-label" :for="id">{{ label }}</label>
        <div class="tw:relative">
            <i
                v-if="icon"
                :class="`bi bi-${icon}`"
                class="tw:pointer-events-none tw:absolute tw:top-1/2 tw:left-3 tw:-translate-y-1/2 tw:text-slate-400"
            ></i>
            <input
                :id
                v-model="model"
                type="text"
                class="ct-input"
                :class="[icon ? 'tw:pl-9' : '', large ? 'tw:py-2.5 tw:text-base' : '']"
            >
        </div>
        <p v-if="helpText" class="ct-help">{{ helpText }}</p>
    </div>
</template>
