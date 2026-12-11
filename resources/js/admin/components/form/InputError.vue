<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{ message?: string | string[] | null }>();
const messages = computed(() => [props.message].flat().filter((message): message is string => !!message));
</script>

<template>
    <ul v-if="messages.length" class="text-sm text-red-600 space-y-1">
        <li v-for="m in messages" :key="m">{{ m }}</li>
    </ul>
</template>
