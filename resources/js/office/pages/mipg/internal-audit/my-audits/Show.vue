<script setup lang="ts">
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiDetails, UiPanel } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import IaRecordHeader from '@/office/components/internal-audit/IaRecordHeader.vue';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { shortDate } from '@/office/formatting/archive';
import * as mine from '@/routes/office/mipg/internal_audit/my_audits';
import { AUDIT_BADGES, type AuditSummary } from '@/office/types/internalAudit';

/** An audit as who is audited sees it. */
const props = defineProps<{ audit: AuditSummary & { pending: string[]; can_sign: boolean } }>();

const messages = useMessages();
const { busy, send } = useArchiveRequest();
const number = props.audit.number;

const headerItems = computed(() => [
    { label: 'Equipo auditor', value: props.audit.team },
    { label: 'Fechas', value: `${shortDate(props.audit.starts_on)} a ${shortDate(props.audit.ends_on)}` },
    ...(props.audit.opening_on ? [{ label: 'Reunión de apertura', value: shortDate(props.audit.opening_on) }] : []),
]);

const audited = computed(() => [
    { label: 'Objetivo', value: props.audit.objective, wide: true },
    { label: 'Alcance', value: props.audit.scope, wide: true },
    { label: 'Criterios', value: props.audit.criteria, wide: true },
    ...(props.audit.period_from || props.audit.period_until ? [{ label: 'Periodo', value: `${shortDate(props.audit.period_from) || '…'} a ${shortDate(props.audit.period_until) || '…'}` }] : []),
    { label: 'Carta de compromiso', value: `${props.audit.commitment_signed_by} · ${props.audit.commitment_signed_at}` },
    { label: 'Carta de representación', value: props.audit.representation_signed_at ? `${props.audit.representation_signed_by} · ${props.audit.representation_signed_at}` : 'Sin firmar' },
]);

async function sign() {
    if (await messages.confirm('¿Firmar la carta de representación?', 'Declara que la información que entregue será veraz, completa y oportuna, y que dará acceso al equipo auditor. Puede leerla antes en «Representación».')) {
        const answer = await send(mine.sign_representation(number));
        if (answer) {
            await messages.success(answer.message);
            router.reload();
        }
    }
}
</script>

<template>
    <DocumentManagement title="Mis auditorías" :search-href="mine.index().url" :back-href="mine.index().url">
        <UiAlert v-if="audit.pending.length" tone="warning" :message="`Pendiente: ${audit.pending.join('; ')}.${audit.can_sign ? '' : ' La firma el responsable de la unidad.'}`"></UiAlert>
        <IaRecordHeader :items="headerItems">
            <template #heading>
                <strong>{{ number }}</strong>
                <UiBadge :tone="AUDIT_BADGES[audit.status as keyof typeof AUDIT_BADGES]" :label="audit.status_label"></UiBadge>
                <span class="text-muted">{{ audit.title }}</span>
            </template>
            <UiButton as="a" icon="print" label="Anuncio" target="_blank" :href="mine.letter({ audit: number, letter: 'notice' }).url"></UiButton>
            <UiButton as="a" icon="print" label="Compromiso" target="_blank" :href="mine.letter({ audit: number, letter: 'commitment' }).url"></UiButton>
            <UiButton as="a" icon="print" label="Representación" target="_blank" :href="mine.letter({ audit: number, letter: 'representation' }).url"></UiButton>
            <UiButton v-if="audit.can_sign && audit.pending.length" variant="primary" icon="check" label="Firmar representación" :disabled="busy" @click="sign"></UiButton>
        </IaRecordHeader>
        <UiPanel title="Qué se va a auditar">
            <UiDetails :items="audited"></UiDetails>
        </UiPanel>
    </DocumentManagement>
</template>
