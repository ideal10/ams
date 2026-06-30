<script setup lang="ts">
defineProps<{
    id: string;
    label: string;
    helpText?: string;
    cols?: number;
    icon?: string;
    large?: boolean;
}>();

const model = defineModel<string | null | undefined>();
</script>

<template>
    <div :class="cols ? `col-md-${cols}` : undefined">
        <label class="field-label" :for="id">{{ label }}</label>
        <div class="position-relative">
            <i
                v-if="icon"
                :class="`bi bi-${icon}`"
                style="position: absolute; left: 0.7rem; top: 50%; transform: translateY(-50%); color: var(--pub-slate-400); pointer-events: none;"
            ></i>
            <input
                :id
                v-model="model"
                type="text"
                class="form-control"
                :style="icon ? 'padding-left: 2rem;' : ''"
            >
        </div>
        <div v-if="helpText" class="form-text" style="font-size: 0.75rem;">
            {{ helpText }}
        </div>
    </div>
</template>
