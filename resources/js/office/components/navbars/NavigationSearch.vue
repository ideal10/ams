<script setup lang="ts">
import Modal from '@/shared/components/Modal.vue';
import NavigationSearchBox from '@/office/components/navbars/NavigationSearchBox.vue';

/** The window of the shortcut search, opened by the navbar (button or Ctrl+K). */
const open = defineModel<boolean>({ default: false });
</script>

<template>
    <Modal v-model="open" title="Ir a…">
        <NavigationSearchBox v-if="open" autofocus @navigated="open = false"></NavigationSearchBox>
    </Modal>
</template>
