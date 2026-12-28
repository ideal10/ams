<script setup lang="ts">
import { computed, inject, ref } from 'vue';
import { UiConfirm, UiToolbar, type UiAction } from '@ideal10/stylebook';
import { useCreatableRoute } from '@/shared/composables/useCreatableRoute';
import type { Actions } from '@/shared/actions_plugin';

/**
 * The action bar of a page (`#actions` slot of the layout): the stylebook's
 * toolbar, with the keyboard shortcuts of every app (Alt+N new, Alt+G save,
 * Alt+B search, Alt+R back) written in each button's tooltip.
 *
 * Order, fixed: Nuevo, Guardar, Buscar, Editar, Eliminar, Exportar PDF/Excel,
 * the default slot (downloads first, then page-specific buttons), Nueva
 * ventana, Duplicar ventana, Atrás, and last the `after-back-btn` slot.
 */
defineOptions({ inheritAttrs: false });

const props = defineProps<{
    // Enable Actions
    enableCreate?: boolean,
    enableSubmit?: boolean,
    enablePdfExport?: boolean,
    enableExcelExport?: boolean,
    enableDelete?: boolean,
    deleteMessage?: string,
    /** Disables "Guardar" (e.g. nothing to save yet). */
    submitDisabled?: boolean,
    /** Shows "Guardar" busy (`form.processing`). */
    submitLoading?: boolean,

    /** Create page URL of the current resource, for show/edit/create pages ('Nuevo' as a link). */
    createHref?: string,
    /** Route name of that create page, checked against the shared `auth.creatableRoutes`. */
    createRoute?: string,

    // Navigation. Both are real links (never `history.back()`), so the target
    // is always the page that makes sense for the current context.
    /** Index page that lists/searches the records of the current context. */
    searchHref?: string,
    /** Edit page of the record being shown ('Editar', right after 'Buscar'). */
    editHref?: string,
    /** Parent page of the current one: the Index of a resource, the record of a nested list. */
    backHref?: string,

    // Disable Default Actions
    disableNewWindow?: boolean,
    disableDuplicateWindow?: boolean,
}>();

const emit = defineEmits(['create', 'submit', 'pdfExport', 'excelExport', 'delete']);

const $actions = inject<Actions>('$actions');
const isCreatable = useCreatableRoute();
const confirmingDelete = ref(false);

const actions = computed(() => {
    const list: UiAction[] = [];

    if (props.enableCreate) {
        list.push({ key: 'new', shortcut: 'Alt+N' });
    }

    if (props.createHref && props.createRoute && isCreatable(props.createRoute)) {
        list.push({ key: 'new-link', label: 'Nuevo', icon: 'add', href: props.createHref, shortcut: props.enableCreate ? undefined : 'Alt+N' });
    }

    if (props.enableSubmit) {
        list.push({ key: 'save', shortcut: 'Alt+G', disabled: props.submitDisabled, loading: props.submitLoading });
    }

    if (props.searchHref) {
        list.push({ key: 'search', href: props.searchHref, shortcut: 'Alt+B' });
    }

    if (props.editHref) {
        list.push({ key: 'edit', href: props.editHref });
    }

    if (props.enableDelete) {
        list.push({ key: 'delete' });
    }

    if (props.enablePdfExport) {
        list.push({ key: 'pdf', label: 'Exportar a PDF' });
    }

    if (props.enableExcelExport) {
        list.push({ key: 'excel', label: 'Exportar a Excel' });
    }

    if (!props.disableNewWindow) {
        list.push({ key: 'window' });
    }

    if (!props.disableDuplicateWindow) {
        list.push({ key: 'duplicate' });
    }

    if (props.backHref) {
        list.push({ key: 'back', href: props.backHref, shortcut: 'Alt+R' });
    }

    return list;
});

function onAction(key: string): void {
    if (key === 'new') {
        emit('create');
    } else if (key === 'save') {
        emit('submit');
    } else if (key === 'delete') {
        confirmingDelete.value = true;
    } else if (key === 'pdf') {
        emit('pdfExport');
    } else if (key === 'excel') {
        emit('excelExport');
    } else if (key === 'window') {
        $actions?.newWindow();
    } else if (key === 'duplicate') {
        $actions?.duplicateWindow();
    }
}
</script>

<template>
    <!--
        The toolbar draws its own buttons first and the default slot after them.
        The window, duplicate and back buttons are moved after the slot, and the
        `after-back-btn` slot after them, with `order`.
    -->
    <UiToolbar
        v-bind="$attrs"
        label="Acciones"
        class="[&_[data-key=window]]:order-1 [&_[data-key=duplicate]]:order-1 [&_[data-key=back]]:order-1"
        :actions="actions"
        @action="onAction"
    >
        <slot></slot> <!-- Custom buttons: downloads, then page-specific actions -->

        <span class="contents *:order-2">
            <slot name="after-back-btn"></slot> <!-- Exit-like custom buttons, after "Atrás" -->
        </span>
    </UiToolbar>

    <UiConfirm
        v-model="confirmingDelete"
        title="Confirmar eliminación"
        :message="deleteMessage ?? '¿Confirmar eliminación?'"
        tone="danger"
        confirm-text="Eliminar"
        @confirm="emit('delete')"
    ></UiConfirm>
</template>
