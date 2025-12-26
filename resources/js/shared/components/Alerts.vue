<script setup lang="ts">
import { useFlashMessages } from '@/shared/composables/useFlashMessages';
import Alert from '@/shared/components/Alert.vue';

const flashMsgs = useFlashMessages();
</script>

<template>
    <Alert v-if="flashMsgs.error" :message="`${flashMsgs.error} (${flashMsgs.raw_error})`" type="danger" dismissable></Alert>

    <Alert v-if="flashMsgs.warning" :message="flashMsgs.warning" type="warning" dismissable></Alert>

    <Alert v-if="flashMsgs.success" :message="flashMsgs.success" type="success" dismissable></Alert>

    <Alert v-if="flashMsgs.info" :message="flashMsgs.info" type="info" dismissable></Alert>
</template>
