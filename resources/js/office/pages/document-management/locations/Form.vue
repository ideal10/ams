<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { UiAlert, UiButton, UiDetails, UiDocumentCard, UiEmpty, UiFormGrid, UiFormStatus, UiInput, UiList, UiPanel, UiSelect } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { useUnsavedChanges } from '@/office/composables/useUnsavedChanges';
import { counted } from '@/office/formatting/archive';
import { create, index, show, store, update } from '@/routes/office/document_management/locations';
import type { ArchivePlace, LocationKind, Neighbors, PlaceOption } from '@/office/types/documentManagement';

/** A place of the archive: what is inside and how it is marked. */
const props = defineProps<{
    location: (ArchivePlace & { holders: { number: number; label: string }[]; inside: (ArchivePlace & { places: number })[] }) | null;
    neighbors: Neighbors | null;
    initial: { archive: string; kind: LocationKind; holder: number | null } | null;
    options: { archives: Record<string, string>; kinds: Record<LocationKind, string>; locations: PlaceOption[] };
}>();

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const isNew = props.location === null;
const canCreate = can('document_management.archive_locations.create');
const isEditable = isNew || can('document_management.archive_locations.manage');

const form = ref({
    archive: props.initial?.archive ?? '',
    kind: props.initial?.kind ?? ('deposit' as LocationKind),
    holder: props.initial?.holder ?? ('' as number | ''),
    code: props.location?.code ?? '',
    name: props.location?.name ?? '',
});
const { hasChanges, allowLeaving } = useUnsavedChanges(() => form.value, () => isEditable);

const KIND_ICONS: Record<LocationKind, string> = { deposit: 'building', shelf: 'list', tier: 'grid', box: 'box' };

const kinds = Object.entries(props.options.kinds) as [LocationKind, string][];
const levelOf = (kind: LocationKind) => kinds.findIndex(([key]) => key === kind);

/** The kinds that fit in the open place: the ones after its own. */
const kindsInside = computed(() => (props.location ? kinds.slice(levelOf(props.location.kind) + 1) : []));
/** The places of the same archive and of a higher level. */
const possibleHolders = computed(() => props.options.locations.filter((place) => place.archive === form.value.archive && levelOf(place.kind) < levelOf(form.value.kind)));
const lacksHolder = computed(() => form.value.kind !== 'deposit' && !possibleHolders.value.length);

const holderHelp = computed(() => {
    if (form.value.kind === 'deposit') {
        return 'El depósito es el primer nivel. Después cree sus estantes, entrepaños y cajas, y diga dentro de cuál va cada uno.';
    }

    return lacksHolder.value
        ? `En ${props.options.archives[form.value.archive]} aún no hay dónde ponerla: cree primero el depósito.`
        : 'En «Dentro de» salen las ubicaciones activas del mismo archivo y de un nivel superior.';
});

/** Another archive or kind keeps the holder only while it still fits. */
function adjustHolder() {
    if (!possibleHolders.value.some((place) => place.number === form.value.holder)) {
        form.value.holder = '';
    }
}

const archiveOptions = computed(() => Object.entries(props.options.archives).map(([value, label]) => ({ value, label })));
const kindOptions = computed(() => kinds.map(([value, label]) => ({ value, label })));
const holderOptions = computed(() => [{ value: '', label: 'Ninguna' }, ...possibleHolders.value.map((place) => ({ value: place.number, label: place.path }))]);

const cardData = computed(() => {
    const place = props.location;
    if (!place) {
        return [];
    }

    return [
        { label: 'Ubicación', value: `${place.label}${place.name ? ` · ${place.name}` : ''}`, wide: true },
        { label: 'Dónde está', key: 'path', value: place.path, wide: true },
    ];
});

const insideItems = computed(() => (props.location?.inside ?? []).map((place) => ({
    id: place.id,
    label: `${place.label}${place.name ? ` · ${place.name}` : ''}`,
    href: show(place.number).url,
    icon: KIND_ICONS[place.kind],
    badge: place.is_active ? '' : 'Inactivo',
    tone: 'danger' as const,
    meta: `${place.places ? `${counted(place.places, 'lugar', 'lugares')} · ` : ''}${counted(place.files, 'expediente')}`,
})));

/** The place the person types a code of, or an alert when there is none. */
function goTo(code: number) {
    router.visit(show(code).url, {
        onHttpException: () => {
            messages.alert(`No existe un registro con el código ${code}, o no lo puede abrir.`);

            return false;
        },
    });
}

const createHere = (kind: LocationKind) => create({ query: { archive: props.location!.archive, kind, holder: props.location!.number } }).url;

async function save() {
    if (busy.value || !isEditable) {
        return;
    }
    if (form.value.code.trim() === '') {
        messages.alert('Falta el número o la letra.');
        return;
    }
    if (!(await messages.confirm(isNew ? '¿Está seguro de guardar?' : '¿Está seguro de guardar los cambios?'))) {
        return;
    }
    const answer = await send(props.location ? update(props.location.number) : store(), form.value);
    if (answer) {
        await messages.success(answer.message, 'Guardado');
        allowLeaving();
        router.visit(show(answer.id!).url);
    }
}
</script>

<template>
    <DocumentManagement
        title="Ubicaciones de archivo" :create-href="create().url" create-route="office.document_management.locations.create" :search-href="index({ query: { marked: location?.number } }).url"
        :back-href="index({ query: { marked: location?.number } }).url" :enable-submit="isEditable" @submit="save"
    >
        <div class="flex flex-wrap items-center justify-between gap-gap">
            <UiAlert tone="info">
                <template v-if="isEditable">Los campos con * son obligatorios.<template v-if="isNew"> El código se asigna al guardar.</template></template><template v-else>Solo puede consultar el registro.</template>
            </UiAlert>
            <UiFormStatus v-if="isEditable" :mode="isNew ? 'creating' : 'editing'" :dirty="hasChanges"></UiFormStatus>
        </div>

        <UiDocumentCard
            v-if="location && neighbors" :key="location.number" label="Código" :number="location.number" :previous="neighbors.previous as number | null" :next="neighbors.next as number | null"
            :status="{ label: location.is_active ? 'Activo' : 'Inactivo', tone: location.is_active ? 'success' : 'danger' }" :data="cardData" @go="goTo"
        >
            <template #path>
                <nav aria-label="Dónde está">{{ location.archive_label }}<template v-for="holder in location.holders" :key="holder.number"> › <Link :href="show(holder.number).url" class="text-primary hover:underline">{{ holder.label }}</Link></template> › {{ location.label }}</nav>
            </template>
        </UiDocumentCard>

        <div class="grid gap-gap" :class="location ? 'lg:grid-cols-2' : ''">
            <UiPanel v-if="location" icon="folder" title="Qué hay dentro" :count="location.files">
                <template v-if="canCreate && location.is_active && kindsInside.length" #actions>
                    <UiButton v-for="[kind, name] in kindsInside" :key="kind" size="sm" icon="add" :label="name" :title="`Agregar aquí: ${name}`" :href="createHere(kind)"></UiButton>
                </template>
                <UiList v-if="insideItems.length" :items="insideItems"></UiList>
                <UiEmpty v-else :title="location.files ? `Aquí van ${counted(location.files, 'expediente')}` : 'Todavía no hay nada aquí'" :text="location.kind === 'box' ? 'Los expedientes se ponen aquí desde su propia pantalla, en el campo Ubicación.' : 'No tiene estantes, entrepaños ni cajas.'" icon="box"></UiEmpty>
            </UiPanel>

            <UiPanel v-if="isEditable" :title="location ? 'Cómo está marcada' : 'Ubicación'">
                <div class="flex flex-col gap-gap">
                    <UiAlert v-if="isNew" :tone="lacksHolder ? 'warning' : 'info'">{{ holderHelp }}</UiAlert>
                    <UiFormGrid :columns="2">
                        <template v-if="isNew">
                            <UiSelect id="location-archive" v-model="form.archive" label="Archivo" required :options="archiveOptions" @update:model-value="adjustHolder"></UiSelect>
                            <UiSelect id="location-kind" v-model="form.kind" label="Tipo" required :options="kindOptions" @update:model-value="adjustHolder"></UiSelect>
                            <UiSelect v-if="form.kind !== 'deposit'" id="location-holder" v-model="form.holder" label="Dentro de" :options="holderOptions"></UiSelect>
                        </template>
                        <UiInput id="location-code" v-model="form.code" label="Número o letra" required maxlength="20" placeholder="Como está marcado: 1, 02, A"></UiInput>
                        <UiInput id="location-name" v-model="form.name" label="Nombre" maxlength="100"></UiInput>
                    </UiFormGrid>
                </div>
            </UiPanel>
            <UiPanel v-else-if="location" title="Datos">
                <UiDetails :items="[{ label: 'Archivo', value: location.archive_label }, { label: 'Tipo', value: location.kind_label }, { label: 'Ubicación', value: location.path, wide: true }]"></UiDetails>
            </UiPanel>
        </div>
    </DocumentManagement>
</template>
