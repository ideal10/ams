<script setup lang="ts">
import Alert from '@/shared/components/Alert.vue';
import { useFlashMessages } from '@/shared/composables/useFlashMessages';

const flashMessages = useFlashMessages();
</script>

<template>
    <Alert v-if="flashMessages.error" :message="flashMessages.error" :action="flashMessages.errorAction" type="danger" dismissable></Alert>

    <Alert v-if="flashMessages.warning" :message="flashMessages.warning" type="warning" dismissable></Alert>

    <Alert v-if="flashMessages.success" :message="flashMessages.success" type="success" dismissable></Alert>

    <Alert v-if="flashMessages.info" :message="flashMessages.info" type="info" dismissable></Alert>
</template>
