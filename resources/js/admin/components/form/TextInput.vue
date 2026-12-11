<script setup lang="ts">
import { onMounted, ref } from 'vue';

// <input class="field-input">. `autofocus` also works after an Inertia
// visit, not only on a full page load.
const model = defineModel<string | number | null>({ default: '' });
const props = defineProps<{ autofocus?: boolean }>();

const input = ref<HTMLInputElement | null>(null);
onMounted(() => {
    if (props.autofocus) {
        input.value?.focus();
    }
});
defineExpose({ focus: () => input.value?.focus() });
</script>

<template>
    <input ref="input" v-model="model" class="field-input" :autofocus="autofocus">
</template>
