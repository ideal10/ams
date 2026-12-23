<script setup lang="ts">
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiFormStatus } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import ArchiveFileFields from '@/office/components/document-management/ArchiveFileFields.vue';
import DmPersonDialog from '@/office/components/document-management/DmPersonDialog.vue';
import ArchiveSetupNotices from '@/office/components/document-management/ArchiveSetupNotices.vue';
import { useArchiveFileForm } from '@/office/composables/useArchiveFileForm';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { useUnsavedChanges } from '@/office/composables/useUnsavedChanges';
import { create, index, show, store } from '@/routes/office/mipg/document_management/archive_files';
import type { ArchiveFileOptions, Person, SetupNotice } from '@/office/types/documentManagement';

/** The data of a new file. Its documents are added once it is saved. */
const props = defineProps<{ options: ArchiveFileOptions; notices: SetupNotice[]; accessNotice: string }>();

const messages = useMessages();
const { busy, send } = useArchiveRequest();
const { form, partyName, chooseParty, missing } = useArchiveFileForm(null, props.options.today);
const { hasChanges, allowLeaving } = useUnsavedChanges(() => form.value);
const isPicking = ref(false);
/** Without a table there are no series to choose: the notice is all there is. */
const hasSchedule = computed(() => !props.notices.some(({ is_required }) => is_required));

function pick(person: Person | null) {
    chooseParty(person);
    isPicking.value = false;
}

async function save() {
    if (busy.value) {
        return;
    }
    if (missing()) {
        messages.alert(missing());
        return;
    }
    if (await messages.confirm('¿Está seguro de guardar el expediente?')) {
        const answer = await send(store(), { ...form.value });
        if (answer) {
            await messages.success(answer.message);
            allowLeaving();
            router.visit(show(String(answer.id)).url);
        }
    }
}
</script>

<template>
    <DocumentManagement title="Expedientes" :create-href="create().url" create-route="office.mipg.document_management.archive_files.create" :search-href="index().url" :back-href="index().url" :enable-submit="hasSchedule" @submit="save">
        <ArchiveSetupNotices :notices="notices"></ArchiveSetupNotices>
        <template v-if="hasSchedule">
            <div class="flex items-center justify-between gap-gap">
                <p class="text-note text-muted">Los campos con <span class="text-danger">*</span> son obligatorios. El número se asigna al guardar; después se agregan los documentos.</p>
                <UiFormStatus mode="creating" :dirty="hasChanges"></UiFormStatus>
            </div>
            <UiAlert v-if="accessNotice" tone="warning">{{ accessNotice }}</UiAlert>
            <UiAlert v-else-if="!options.series.length" tone="warning">Su dependencia no tiene series en la Tabla de Retención Documental vigente. Si debería tenerlas, revise su cargo en Financiero o avise a quien administra la tabla.</UiAlert>
            <ArchiveFileFields v-model="form" :options="options" :file="null" :party-name="partyName" @pick-party="isPicking = true"></ArchiveFileFields>
        </template>
        <DmPersonDialog v-if="isPicking" title="Buscar tercero" source="parties" :clear-label="form.party_identification ? 'Dejar sin tercero' : undefined" @choose="pick" @close="isPicking = false"></DmPersonDialog>
    </DocumentManagement>
</template>
