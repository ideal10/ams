<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { UiAlert, UiButton, UiInput, UiModal } from '@ideal10/stylebook';
import DateField from '@/shared/components/date-picker/DateField.vue';
import { useMessages } from '@/office/composables/useMessages';

/** Draws the message `useMessages` has open. */
const { state, respond } = useMessages();

const value = ref('');
const error = ref('');
const box = ref<HTMLElement | null>(null);

const TONES = { success: 'success', error: 'danger', warning: 'warning' } as const;
const isOpen = computed(() => Boolean(state.current));

watch(() => state.current, async (message) => {
    if (!message) {
        return;
    }
    value.value = message.input?.value ?? '';
    error.value = '';
    await nextTick();
    (box.value?.querySelector<HTMLElement>('input, button[type=submit]'))?.focus();
});

function accept() {
    const input = state.current?.input;
    if (input && !value.value.trim()) {
        error.value = input.missing;
        return;
    }
    respond(input ? value.value.trim() : true);
}
</script>

<template>
    <UiModal :model-value="isOpen" persistent size="sm" :title="state.current?.title ?? ''" class="dm-message" @keydown.esc.stop="respond(false)">
        <form v-if="state.current" ref="box" class="flex flex-col gap-gap" role="alertdialog" @submit.prevent="accept">
            <UiAlert :tone="TONES[state.current.kind]" :message="state.current.text ?? ''"></UiAlert>
            <div v-if="state.current.input" class="flex flex-col gap-1">
                <label class="text-note text-muted" for="dm-message-input">{{ state.current.input.label }}</label>
                <DateField v-if="state.current.input.type === 'date'" id="dm-message-input" v-model="value"></DateField>
                <UiInput v-else id="dm-message-input" v-model="value" :maxlength="state.current.input.maxlength"></UiInput>
                <p v-if="error" class="m-0 text-note text-danger-text" role="alert">{{ error }}</p>
            </div>
            <div class="flex justify-end gap-gap">
                <UiButton v-if="state.current.cancelLabel" :label="state.current.cancelLabel" @click="respond(false)"></UiButton>
                <UiButton type="submit" variant="primary" :label="state.current.confirmLabel"></UiButton>
            </div>
        </form>
    </UiModal>
</template>
