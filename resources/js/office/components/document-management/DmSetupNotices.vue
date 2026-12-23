<script setup lang="ts">
import { UiAlert, UiButton } from '@ideal10/stylebook';
import type { SetupNotice } from '@/office/types/documentManagement';

/** What is missing to use the screen, with the button to set it up for who may. It goes before the content. */
defineProps<{ notices: SetupNotice[] }>();
</script>

<template>
    <div v-if="notices.length" class="flex flex-col gap-gap">
        <UiAlert v-for="notice in notices" :key="notice.key" :tone="notice.is_required ? 'warning' : 'info'">
            <div class="flex items-center justify-between gap-gap">
                <span>{{ notice.message }}<template v-if="!notice.url"> Pídaselo al encargado del archivo.</template></span>
                <UiButton v-if="notice.url" size="sm" :variant="notice.is_required ? 'primary' : 'outline'" :label="notice.button" :href="notice.url"></UiButton>
            </div>
        </UiAlert>
    </div>
</template>
