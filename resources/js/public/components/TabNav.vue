<script setup lang="ts">
type Tab = { key: string; label: string };

defineProps<{ tabs: Tab[] }>();
const model = defineModel<string>({ required: true });
</script>

<template>
    <ul class="nav nav-pills nav-pills-pub gap-2 mb-4">
        <li v-for="tab in tabs" :key="tab.key" class="nav-item">
            <button
                type="button"
                class="nav-link"
                :class="{ active: model === tab.key }"
                @click="model = tab.key"
            >
                {{ tab.label }}
            </button>
        </li>
    </ul>
</template>
