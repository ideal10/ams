<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiFormRow, UiIcon, UiInput, UiPanel, UiStatusToggle, UiTable, type UiColumn } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { plain } from '@/office/formatting/archive';
import { index as moduleIndex } from '@/routes/office/document_management';
import { active_toggle, create, show } from '@/routes/office/document_management/locations';
import type { ArchivePlace, LocationKind } from '@/office/types/documentManagement';

type Row = ArchivePlace & { level: number };

/** The places of each archive as a tree that opens level by level. */
const props = defineProps<{ locations: Row[]; archives: Record<string, string>; marked: number | null }>();

/** The kind the form proposes for what goes inside another; it may be changed there. */
const KIND_ICONS: Record<LocationKind, string> = { deposit: 'building', shelf: 'list', tier: 'grid', box: 'box' };

const NEXT_KIND: Record<LocationKind, LocationKind> = { deposit: 'shelf', shelf: 'tier', tier: 'box', box: 'box' };

const { can } = usePermissions();
const messages = useMessages();
const { busy, send } = useArchiveRequest();
const canCreate = can('document_management.archive_locations.create');
const canManage = can('document_management.archive_locations.manage');

const columns = computed<UiColumn[]>(() => [
    { key: 'label', label: 'Ubicación' },
    { key: 'files', label: 'Expedientes', align: 'center' },
    ...(canCreate ? [{ key: 'add', label: 'Agregar', align: 'center' as const }] : []),
    { key: 'is_active', label: 'Estado', align: 'center' },
]);

const search = ref('');
/** What the person opened (true) or closed (false). */
const unfolded = ref<Record<string, boolean>>({});

const byId = computed(() => new Map(props.locations.map((row) => [row.id, row])));
const holders = computed(() => new Set(props.locations.map((row) => row.parent_id)));

const holdsMarked = computed(() => {
    const ids = new Set<string>();
    let row = props.locations.find(({ number }) => number === props.marked);
    while (row?.parent_id) {
        ids.add(row.parent_id);
        row = byId.value.get(row.parent_id);
    }

    return ids;
});

/** At first the deposits are open, and what holds the place the person comes back from. */
const isOpen = (row: Row) => search.value.trim() !== '' || (unfolded.value[row.id] ?? (row.level === 0 || holdsMarked.value.has(row.id)));

function toggle(row: Row) {
    if (holders.value.has(row.id) && search.value.trim() === '') {
        unfolded.value[row.id] = !isOpen(row);
    }
}

function toggleAll(open: boolean) {
    unfolded.value = Object.fromEntries(props.locations.map((row) => [row.id, open]));
}

/** The rows of the tree by archive. A search looks in the whole path, so a match brings what it holds, and what holds it is added. */
const trees = computed(() => {
    const text = plain(search.value);
    const matches = new Set<string>();
    props.locations.filter((row) => plain(`${row.archive_label} / ${row.path}`).includes(text)).forEach((row) => {
        for (let place: Row | undefined = row; place; place = place.parent_id ? byId.value.get(place.parent_id) : undefined) {
            matches.add(place.id);
        }
    });
    // The list goes from the outside in: a holder is always seen before what is inside it.
    const shown = new Set<string>();
    const rows = props.locations.filter((row) => {
        const holder = row.parent_id ? byId.value.get(row.parent_id) : undefined;
        const isShown = matches.has(row.id) && (!holder || (shown.has(holder.id) && isOpen(holder)));
        if (isShown) {
            shown.add(row.id);
        }

        return isShown;
    });

    return Object.entries(props.archives).map(([key, name]) => ({
        key,
        name,
        rows: rows.filter((row) => row.archive === key),
        files: props.locations.filter((row) => row.archive === key && row.level === 0).reduce((total, row) => total + row.files, 0),
    }));
});

const markedId = computed(() => props.locations.find(({ number }) => number === props.marked)?.id ?? null);
const emptyText = computed(() => (search.value.trim() ? 'Nada coincide con la búsqueda.' : 'Todavía no tiene ubicaciones: empiece por un depósito.'));

const open = (row: Row) => router.visit(show(row.number).url);
const createIn = (archive: string, kind: LocationKind, holder?: number) => create({ query: { archive, kind, holder } }).url;

async function changeStatus(row: Row) {
    if (!busy.value && (await messages.confirm(`¿${row.is_active ? 'Desactivar' : 'Activar'} ${row.path}?`))) {
        const answer = await send(active_toggle(row.number), { is_active: !row.is_active });
        if (answer) {
            router.reload({ only: ['locations'] });
        }
    }
}

onMounted(() => nextTick(() => document.querySelector('.ui-table__row--selected')?.scrollIntoView({ block: 'center' })));
</script>

<template>
    <DocumentManagement title="Ubicaciones de archivo" :create-href="create().url" create-route="office.document_management.locations.create" :back-href="moduleIndex().url">
        <UiFormRow>
            <UiInput id="location-search" v-model="search" type="search" class="ui-span-2" label="Buscar" placeholder="Por ejemplo: caja 12, contratos"></UiInput>
            <div class="ui-span-auto flex items-end gap-gap">
                <UiButton icon="chevron-down" label="Desplegar todo" @click="toggleAll(true)"></UiButton>
                <UiButton icon="chevron-up" label="Contraer todo" @click="toggleAll(false)"></UiButton>
            </div>
        </UiFormRow>
        <UiAlert tone="info">Haga clic en una fila para ver lo que tiene dentro y en su nombre para abrirla.</UiAlert>
        <UiPanel v-for="tree in trees" :key="tree.key" flush :title="tree.name" :count="tree.files">
            <template v-if="canCreate" #actions><UiButton size="sm" icon="add" label="Depósito" :href="createIn(tree.key, 'deposit')"></UiButton></template>
            <UiTable clickable openable :columns="columns" :rows="tree.rows" :current="markedId" :empty="emptyText" @row-click="toggle" @open="open">
                <template #cell-label="{ row }">
                    <span class="flex items-center gap-1" :style="{ paddingLeft: `${row.level * 1.25}rem` }">
                        <UiButton v-if="holders.has(row.id)" variant="ghost" size="sm" icon-only :icon="isOpen(row) ? 'chevron-down' : 'chevron-right'" :label="`${isOpen(row) ? 'Contraer' : 'Desplegar'} ${row.label}`" :aria-expanded="isOpen(row)" @click.stop="toggle(row)"></UiButton>
                        <span v-else class="inline-block w-6"></span>
                        <UiIcon :name="KIND_ICONS[row.kind as LocationKind]" size="sm"></UiIcon>
                        <Link :href="show(row.number).url" title="Abrir" class="text-primary hover:underline">{{ row.label }}</Link>
                        <span v-if="row.name" class="text-muted">{{ row.name }}</span>
                    </span>
                </template>
                <template #cell-files="{ row }">{{ row.files || '—' }}</template>
                <template #cell-add="{ row }">
                    <UiButton v-if="row.is_active && row.kind !== 'box'" variant="ghost" size="sm" icon="add" icon-only :title="`Agregar dentro de ${row.label}`" :label="`Agregar dentro de ${row.label}`" :href="createIn(row.archive, NEXT_KIND[row.kind as LocationKind], row.number)"></UiButton>
                </template>
                <template #cell-is_active="{ row }">
                    <UiStatusToggle v-if="canManage" off-tone="danger" :model-value="row.is_active" :aria-label="`Estado de ${row.path}`" @update:model-value="changeStatus(row as Row)"></UiStatusToggle>
                    <UiBadge v-else :tone="row.is_active ? 'success' : 'danger'" :label="row.is_active ? 'Activo' : 'Inactivo'"></UiBadge>
                </template>
            </UiTable>
        </UiPanel>
    </DocumentManagement>
</template>
