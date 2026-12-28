<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { UiAlert, UiButton, type UiTone } from '@ideal10/stylebook';
import { useFlashMessages } from '@/shared/composables/useFlashMessages';

/**
 * The flash messages of the page as dismissible stylebook alerts: red for
 * what failed, amber for what to look at, green for what went well and blue
 * for how the page works. An error may carry a link to the page that fixes it.
 *
 * Dismissal is the alert's own. A new visit (also back to the same page, as a
 * POST that redirects to its own list) shows the messages again.
 */
const flash = useFlashMessages();
const page = usePage();

const visit = ref(0);

watch(() => page.props, () => {
    visit.value++;
});

type FlashAlert = { tone: UiTone; text?: string; action?: { label: string; href: string } };

const messages = computed(() => {
    const alerts: FlashAlert[] = [
        { tone: 'danger', text: flash.error, action: flash.errorAction },
        { tone: 'warning', text: flash.warning },
        { tone: 'success', text: flash.success },
        { tone: 'info', text: flash.info },
    ];

    return alerts.filter(alert => alert.text);
});
</script>

<template>
    <UiAlert
        v-for="message in messages"
        :key="`${message.tone}-${visit}`"
        :tone="message.tone"
        :message="message.text"
        dismissible
    >
        <template v-if="message.action" #actions>
            <UiButton size="sm" :href="message.action.href" :label="message.action.label" icon-end="arrow-right"></UiButton>
        </template>
    </UiAlert>
</template>
