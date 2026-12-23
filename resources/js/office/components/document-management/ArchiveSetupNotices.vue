<script setup lang="ts">
import { UiAlert, UiButton } from '@ideal10/stylebook';
import type { SetupNotice } from '@/office/types/documentManagement';

/** What is missing to use the screen, with the button to set it up for who may. It goes before the content. */
defineProps<{ notices: SetupNotice[] }>();
</script>

<template>
    <div v-if="notices.length" class="flex flex-col gap-gap">
        <UiAlert v-for="notice in notices" :key="notice.key" :tone="notice.is_required ? 'danger' : 'warning'">
            <span>{{ notice.message }}<template v-if="!notice.url"> Pídaselo al encargado del archivo.</template></span>
            <template v-if="notice.url" #actions>
                <UiButton size="sm" :variant="notice.is_required ? 'primary' : 'outline'" :href="notice.url" :label="notice.button"></UiButton>
            </template>
        </UiAlert>
    </div>
</template>
