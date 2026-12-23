<script setup lang="ts">
import IaDocuments from '@/office/components/internal-audit/IaDocuments.vue';
import { FINDING_PARTS, type AuditFinding } from '@/office/types/internalAudit';

/** A finding to read, with the answer of who is audited and the decision. */
defineProps<{ finding: AuditFinding; urlFor: (document: string) => string }>();
</script>

<template>
    <div class="flex flex-col gap-2">
        <dl class="ui-details">
            <div v-for="(label, key) in FINDING_PARTS" :key="key" class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">{{ label }}</dt><dd class="ui-details__value">{{ finding[key] }}</dd></div>
            <div class="ui-details__item"><dt class="ui-details__term">Criticidad</dt><dd class="ui-details__value">{{ finding.criticality_label }} · probabilidad {{ finding.probability }}, impacto {{ finding.impact }}{{ finding.is_materialized ? ', riesgo materializado' : '' }}</dd></div>
            <div v-if="finding.responded_at" class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">Respuesta del auditado</dt><dd class="ui-details__value">{{ finding.is_accepted ? 'Acepta el hallazgo.' : 'No acepta el hallazgo.' }} {{ finding.response }}<span class="block text-note text-muted">{{ finding.responded_by }} · {{ finding.responded_at }}</span></dd></div>
            <div v-if="finding.decided_at" class="ui-details__item ui-details__item--wide"><dt class="ui-details__term">Decisión de Control Interno</dt><dd class="ui-details__value">{{ finding.status_label }}. {{ finding.decision_reason }}<span class="block text-note text-muted">{{ finding.decided_by }} · {{ finding.decided_at }}</span></dd></div>
        </dl>
        <IaDocuments :documents="finding.documents" :url-for="urlFor"></IaDocuments>
    </div>
</template>
