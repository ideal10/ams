<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';

/**
 * Annuls a document, or restores an annulled one, always after a confirmation.
 * Only for the document's own page: lists never annul.
 */
const { annulled, annulHref, restoreHref, message = '¿Confirmar la anulación?' } = defineProps<{
    annulled: boolean;
    annulHref: string;
    restoreHref: string;
    permission: string;
    /** What annulling does, for the confirmation. */
    message?: string;
}>();
</script>

<template>
    <ConfirmAction
        bar
        :permission
        :icon="annulled ? 'refresh' : 'ban'"
        :label="annulled ? 'Restaurar' : 'Anular'"
        :variant="annulled ? 'primary' : 'danger'"
        :message="annulled ? '¿Confirmar la restauración?' : message"
        @confirm="router.post(annulled ? restoreHref : annulHref)"
    ></ConfirmAction>
</template>
