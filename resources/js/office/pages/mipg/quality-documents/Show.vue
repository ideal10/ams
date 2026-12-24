<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { UiAlert, UiBadge, UiButton, UiDetails, UiIcon, UiInput, UiPanel } from '@ideal10/stylebook';
import QdDocumentDialog from '@/office/components/quality-documents/QdDocumentDialog.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { fileSize, shortDate } from '@/office/formatting/archive';
import { file, improve, index, repeal, restore, show } from '@/routes/office/mipg/quality_documents';
import type { Neighbors } from '@/office/types/documentManagement';
import { QUALITY_BADGES, type QualityDocumentDetail, type QualityOption, type QualityProcessOption, type QualityTypeOption, type QualityVersion } from '@/office/types/qualityDocuments';

/** A quality document, what can be done with it, and every version it had. */
const props = defineProps<{ document: QualityDocumentDetail; neighbors: Neighbors; processes: QualityProcessOption[]; types: QualityTypeOption[]; policies: QualityOption[]; today: string }>();

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const canManage = can('mipg.quality_documents.manage');
const dialog = ref<'version' | 'correct' | null>(null);
const fileUrl = (version: QualityVersion) => file({ document: props.document.code, number: version.number }).url;

/** The tone of the status: the badge name without its prefix. */
const statusTone = computed(() => QUALITY_BADGES[props.document.status]);

const details = computed(() => [
    { label: 'Código', value: props.document.code },
    { label: 'Código alterno', value: props.document.alternate_code || '—' },
    ...(props.document.is_policy ? [{ label: 'Política', value: props.document.policy_name || '—' }] : []),
    { label: 'Responsable', value: props.document.responsible_name || '—' },
    ...(props.document.status_on ? [{ label: `${props.document.status_label} desde`, value: shortDate(props.document.status_on) }] : []),
    ...(props.document.status_reason ? [{ label: 'Motivo', value: props.document.status_reason, wide: true }] : []),
]);

/** The open document between the ones before and after it; typing another code and Enter opens it. */
const typed = ref(props.document.code);

function go(key: number | string | null) {
    const target = String(key ?? '').trim();
    typed.value = props.document.code;
    if (target === '' || target === props.document.code) {
        return;
    }
    router.visit(show(target).url, {
        onHttpException: () => {
            messages.alert(`No existe un registro con el código ${target}, o no lo puede abrir.`);

            return false;
        },
    });
}

async function finish(answer: Written | null) {
    if (answer) {
        dialog.value = null;
        await messages.success(answer.message);
        router.reload();
    }
}

async function startImprovement() {
    if (await messages.confirm('¿Pasar el documento a mejora?', 'Sigue aplicando mientras se prepara la nueva versión.')) {
        finish(await send(improve(props.document.code)));
    }
}

async function repealIt() {
    const reason = await messages.ask('¿Derogar el documento?', 'Motivo', { text: 'Deja de aplicar, pero se conserva con sus versiones.', button: 'Derogar', maxlength: 500 });
    if (reason !== null) {
        finish(await send(repeal(props.document.code), { reason }));
    }
}

async function restoreIt() {
    if (await messages.confirm('¿Dejar el documento vigente?')) {
        finish(await send(restore(props.document.code)));
    }
}
</script>

<template>
    <DocumentManagement title="Documento de Calidad" :search-href="index().url" :back-href="index().url">
        <div class="flex items-center gap-3 rounded-panel border border-line bg-surface px-3 py-2 shadow-card">
            <UiIcon name="document" class="text-muted"></UiIcon>
            <div class="flex min-w-0 flex-1 flex-col">
                <div class="flex items-center gap-2">
                    <span class="truncate font-semibold text-copy">{{ document.title }}</span>
                    <UiBadge :tone="statusTone" :label="document.status_label"></UiBadge>
                </div>
                <span class="text-note text-muted">{{ document.type_name }} · {{ document.process_name || 'Sin proceso' }}<template v-if="document.version"> · Versión {{ document.version }}</template></span>
            </div>
            <div class="flex items-center gap-1">
                <UiButton size="sm" icon-only icon="chevron-left" title="Documento anterior" :disabled="neighbors.previous === null" @click="go(neighbors.previous)"></UiButton>
                <UiInput
                    :key="document.code"
                    v-model="typed"
                    size="sm"
                    aria-label="Código del documento"
                    title="Escriba un código y pulse Enter para abrirlo"
                    class="w-32"
                    @change="go(typed)"
                ></UiInput>
                <UiButton size="sm" icon-only icon="chevron-right" title="Documento siguiente" :disabled="neighbors.next === null" @click="go(neighbors.next)"></UiButton>
            </div>
        </div>
        <div v-if="canManage" class="flex flex-wrap items-center gap-2">
            <template v-if="document.status !== 'repealed'">
                <UiButton variant="danger-outline" icon="ban" label="Derogar" :disabled="busy" @click="repealIt"></UiButton>
                <UiButton v-if="document.status === 'current'" label="Pasar a mejora" :disabled="busy" @click="startImprovement"></UiButton>
                <UiButton v-else label="Quitar de mejora" :disabled="busy" @click="restoreIt"></UiButton>
                <UiButton label="Corregir" @click="dialog = 'correct'"></UiButton>
                <UiButton variant="primary" icon="add" label="Nueva versión" @click="dialog = 'version'"></UiButton>
            </template>
            <UiButton v-else variant="primary" label="Restablecer" :disabled="busy" @click="restoreIt"></UiButton>
        </div>
        <UiAlert v-if="document.process_number === null" tone="warning">El documento no tiene proceso<template v-if="document.legacy_process">: en Ideal 10 era el {{ document.legacy_process }}, que no se encontró</template>. <template v-if="canManage">Use «Corregir» para asignarlo.</template></UiAlert>

        <div class="grid min-h-0 flex-1 grid-cols-1 content-start gap-gap overflow-auto lg:grid-cols-2">
            <UiPanel title="Datos">
                <UiDetails :items="details"></UiDetails>
            </UiPanel>
            <UiPanel title="Versiones" :count="document.versions.length">
                <ol class="flex flex-col divide-y divide-line">
                    <li v-for="(version, position) in document.versions" :key="version.id" class="flex items-start justify-between gap-3 py-2" :class="{ 'font-medium': position === 0 }">
                        <div class="flex min-w-0 flex-col gap-0.5">
                            <div class="flex items-center gap-2"><strong>{{ version.version ? `Versión ${version.version}` : 'Versión sin dato' }}</strong><UiBadge v-if="version.is_change" label="Mejora o cambio"></UiBadge></div>
                            <span class="text-note text-muted">{{ version.approved_on ? `Aprobada el ${shortDate(version.approved_on)}` : 'Sin fecha de aprobación' }}<template v-if="version.responsible_name"> · {{ version.responsible_name }}</template></span>
                            <p v-if="version.changes" class="text-copy">{{ version.changes }}</p>
                            <span class="text-note text-muted"><template v-if="version.has_file">{{ version.file_name }} · {{ fileSize(version.size) }}</template><template v-else>{{ version.is_file_pending ? 'Archivo por copiar de Ideal 10' : 'Sin archivo' }}</template> · {{ version.created_by ? `Agregada por ${version.created_by}` : 'Traída de Ideal 10' }} el {{ version.created_at }}</span>
                        </div>
                        <div v-if="version.has_file" class="flex shrink-0 items-center gap-1">
                            <UiButton v-if="version.is_viewable" as="a" target="_blank" size="sm" icon="eye" label="Ver" :href="fileUrl(version)"></UiButton>
                            <UiButton as="a" target="_blank" size="sm" icon="download" label="Descargar" :href="`${fileUrl(version)}?download=1`"></UiButton>
                        </div>
                    </li>
                </ol>
            </UiPanel>
        </div>

        <template #dialogs>
            <QdDocumentDialog v-if="dialog" :mode="dialog" :document="document" :processes="processes" :types="types" :policies="policies" :today="today" @written="finish" @close="dialog = null"></QdDocumentDialog>
        </template>
    </DocumentManagement>
</template>
