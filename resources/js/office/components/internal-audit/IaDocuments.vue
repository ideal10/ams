<script setup lang="ts">
import { UiButton } from '@ideal10/stylebook';
import { fileSize } from '@/office/formatting/archive';
import type { AuditDocument } from '@/office/types/internalAudit';

/** Stored documents, to see, download and, where it is allowed, delete. */
defineProps<{ documents: AuditDocument[]; urlFor: (id: string) => string; canDelete?: boolean; empty?: string }>();
defineEmits<{ delete: [document: AuditDocument] }>();
</script>

<template>
    <ul v-if="documents.length || empty" class="m-0 flex list-none flex-col divide-y divide-line rounded-panel border border-line p-0">
        <li v-for="document in documents" :key="document.id" class="flex items-center justify-between gap-2 px-2 py-1">
            <span class="min-w-0">{{ document.name }}<span class="block text-note text-muted">{{ document.uploaded_by }} · {{ document.uploaded_at }} · {{ fileSize(document.size) }}</span></span>
            <span class="flex shrink-0 items-center gap-1">
                <UiButton v-if="document.is_viewable" size="sm" icon="eye" icon-only title="Ver" as="a" target="_blank" :href="urlFor(document.id)"></UiButton>
                <UiButton size="sm" icon="download" icon-only title="Descargar" as="a" :href="`${urlFor(document.id)}?download=1`"></UiButton>
                <UiButton v-if="canDelete" size="sm" variant="danger-outline" icon="trash" icon-only title="Eliminar" @click="$emit('delete', document)"></UiButton>
            </span>
        </li>
        <li v-if="!documents.length" class="px-2 py-1 text-center text-muted">{{ empty }}</li>
    </ul>
</template>
