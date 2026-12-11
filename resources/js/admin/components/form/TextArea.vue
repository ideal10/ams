<script setup lang="ts">
const model = defineModel<string | null>({ default: '' });
</script>

<template>
    <textarea v-model="model" class="field-input"></textarea>
</template>
