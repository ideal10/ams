<script setup lang="ts">
import { computed, ref } from 'vue';
import ActionButton from '@/office/components/actions/ActionButton.vue';
import ActionBarButton from '@/shared/components/ActionBarButton.vue';
import { UiConfirm } from '@ideal10/stylebook';
import { usePermissions } from '@/office/composables/usePermissions';

const props = withDefaults(defineProps<{
    label: string;
    confirmLabel?: string;
    cancelLabel?: string;
    message?: string;
    variant?: 'danger' | 'warning' | 'primary';
    size?: 'sm' | 'md';
    disabled?: boolean;
    /** Render the trigger as a page action bar button (`#actions` slot) instead of a small inline button. */
    bar?: boolean;
    /** Stylebook icon name for the bar trigger (Bootstrap Icons names are translated). */
    icon?: string;
    /** Permission needed to see the action; hidden without it. The server still enforces it. */
    permission?: string;
}>(), {
    confirmLabel: 'Confirmar',
    cancelLabel: 'Cancelar',
    variant: 'danger',
    size: 'sm',
});

const emit = defineEmits<{ confirm: [] }>();

const { can } = usePermissions();
const allowed = computed(() => !props.permission || can(props.permission));

const confirming = ref(false);

const tones = { danger: 'danger', warning: 'warning', primary: 'info' } as const;

function confirm() {
    confirming.value = false;
    emit('confirm');
}
</script>

<template>
    <ActionBarButton
        v-if="allowed && bar"
        :label="label"
        :icon="icon"
        :disabled="disabled"
        @click="confirming = true"
    ></ActionBarButton>

    <ActionButton
        v-else-if="allowed"
        :label="label"
        :size="size"
        variant="outline-secondary"
        :disabled="disabled"
        @click="confirming = true"
    ></ActionButton>

    <UiConfirm
        v-if="allowed"
        v-model="confirming"
        title="Confirmar acción"
        :message="message"
        :tone="tones[variant]"
        :confirm-text="confirmLabel"
        :cancel-text="cancelLabel"
        @confirm="confirm"
    ></UiConfirm>
</template>
