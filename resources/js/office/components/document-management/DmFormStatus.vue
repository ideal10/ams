<script setup lang="ts">
import { UiFormStatus } from '@ideal10/stylebook';

/** Says the form is being created or edited, amber while something is unsaved. */
defineProps<{ creating?: boolean; changes: boolean }>();
</script>

<template>
    <UiFormStatus :mode="creating ? 'creating' : 'editing'" :dirty="changes" :title="changes ? 'Guarde para no perder los cambios.' : undefined"></UiFormStatus>
</template>
