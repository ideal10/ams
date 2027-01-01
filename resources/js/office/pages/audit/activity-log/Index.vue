<script setup lang="ts">
import { computed, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiBadge, UiFilters, UiInput, UiSelect } from '@ideal10/stylebook';
import Layout from '@/office/layouts/Default.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import { index } from '@/actions/App/Office/Http/Controllers/Audit/ActivityLogController';
import { formatTimestamp } from '@/office/formatting/dates';
import type { ActivityLogFilters, ActivityLogOptions, ActivityRow } from '@/office/types/AuditLog';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

const props = defineProps<{
    activities: LengthAwarePaginator<ActivityRow>,
    filters: ActivityLogFilters,
    options: ActivityLogOptions,
}>();

const form = reactive<Record<keyof ActivityLogFilters, string>>({
    log_name: props.filters.log_name ?? '',
    subject_type: props.filters.subject_type ?? '',
    event: props.filters.event ?? '',
    causer_id: props.filters.causer_id ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    property_mutation_id: props.filters.property_mutation_id ?? '',
});

function clearPropertyMutation() {
    form.property_mutation_id = '';
    search();
}

const subjectTypeOptions = computed(() => props.options.subject_types.map(type => ({ value: type.value, label: type.label })));
const eventOptions = computed(() => props.options.events.map(event => ({ value: event, label: event })));
const causerOptions = computed(() => props.options.causers.map(causer => ({ value: causer.id, label: causer.name })));

function clearFilters() {
    Object.assign(form, {
        log_name: '', subject_type: '', event: '', causer_id: '', from: '', to: '', property_mutation_id: '',
    });
    search();
}

function search() {
    const query = Object.fromEntries(Object.entries(form).filter(([, value]) => value));

    router.get(index({ query }), {}, { preserveState: true, preserveScroll: true });
}

function show(value: unknown): string {
    if (value === null || value === undefined) {
        return '—';
    }

    return typeof value === 'object' ? JSON.stringify(value) : String(value);
}

function formatDate(value: string | null): string {
    return value ? formatTimestamp(value, 'es-CO') : '';
}
</script>

<template>
    <Layout title="Auditoría">
        <UiFilters @search="search" @clear="clearFilters">
            <UiSelect v-model="form.subject_type" label="Registro" placeholder="Todos" :options="subjectTypeOptions"></UiSelect>
            <UiSelect v-model="form.event" label="Evento" placeholder="Todos" :options="eventOptions"></UiSelect>
            <UiSelect v-model="form.causer_id" label="Usuario" placeholder="Todos" :options="causerOptions"></UiSelect>
            <UiInput v-model="form.from" label="Desde" type="date"></UiInput>
            <UiInput v-model="form.to" label="Hasta" type="date"></UiInput>
        </UiFilters>

        <div v-if="form.property_mutation_id">
            <UiBadge
                tone="info"
                :label="`Mutación predial ${form.property_mutation_id}`"
                removable
                @remove="clearPropertyMutation"
            ></UiBadge>
        </div>

        <ResourceTable
            :paginator="activities"
            empty-title="No hay actividad registrada."
            empty-message="Ajusta los filtros para ver otros registros."
        >
            <template #headers>
                <th>Fecha</th>
                <th>Usuario</th>
                <th>Evento</th>
                <th>Registro</th>
                <th>Cambios</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="activity in items" :key="activity.id">
                    <td class="whitespace-nowrap">{{ formatDate(activity.created_at) }}</td>
                    <td>{{ activity.is_system ? 'Sistema' : activity.causer }}</td>
                    <td>{{ activity.event }}</td>
                    <td>
                        {{ activity.subject_type }}
                        <small class="block text-muted">{{ activity.subject_id }}</small>
                    </td>
                    <td>
                        <ul v-if="activity.changes.length" class="m-0 list-none p-0 text-note">
                            <li v-for="change in activity.changes" :key="change.attribute">
                                <strong>{{ change.attribute }}:</strong>
                                {{ show(change.old) }} → {{ show(change.new) }}
                            </li>
                        </ul>
                        <ul v-else-if="Object.keys(activity.properties).length" class="m-0 list-none p-0 text-note">
                            <li v-for="(value, key) in activity.properties" :key="key">
                                <strong>{{ key }}:</strong> {{ show(value) }}
                            </li>
                        </ul>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
