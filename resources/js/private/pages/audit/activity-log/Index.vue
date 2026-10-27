<script setup lang="ts">
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import { index } from '@/actions/App/Private/Http/Controllers/Audit/ActivityLogController';
import type { ActivityLogFilters, ActivityLogOptions, ActivityRow } from '@/private/types/AuditLog';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

const props = defineProps<{
    activities: LengthAwarePaginator<ActivityRow>,
    filters: ActivityLogFilters,
    options: ActivityLogOptions,
}>();

const form = reactive<ActivityLogFilters>({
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
    return value ? new Date(value).toLocaleString('es-CO') : '';
}
</script>

<template>
    <Layout title="Auditoría">
        <form class="row g-2 align-items-end mb-3" @submit.prevent="search">
            <div class="col-auto">
                <label class="form-label small mb-0" for="subject_type">Registro</label>
                <select id="subject_type" v-model="form.subject_type" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <option v-for="type in options.subject_types" :key="type.value" :value="type.value">{{ type.label }}</option>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label small mb-0" for="event">Evento</label>
                <select id="event" v-model="form.event" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <option v-for="event in options.events" :key="event" :value="event">{{ event }}</option>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label small mb-0" for="causer_id">Usuario</label>
                <select id="causer_id" v-model="form.causer_id" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <option v-for="causer in options.causers" :key="causer.id" :value="causer.id">{{ causer.name }}</option>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label small mb-0" for="from">Desde</label>
                <input id="from" v-model="form.from" type="date" class="form-control form-control-sm">
            </div>
            <div class="col-auto">
                <label class="form-label small mb-0" for="to">Hasta</label>
                <input id="to" v-model="form.to" type="date" class="form-control form-control-sm">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-sm btn-action">Filtrar</button>
            </div>
            <div v-if="form.property_mutation_id" class="col-12">
                <span class="badge text-bg-info">
                    Mutación predial {{ form.property_mutation_id }}
                    <button type="button" class="btn-close btn-close-white ms-1" aria-label="Quitar filtro" @click="clearPropertyMutation"></button>
                </span>
            </div>
        </form>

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
                    <td class="text-nowrap">{{ formatDate(activity.created_at) }}</td>
                    <td>{{ activity.is_system ? 'Sistema' : activity.causer }}</td>
                    <td>{{ activity.event }}</td>
                    <td>
                        {{ activity.subject_type }}
                        <small class="text-secondary d-block">{{ activity.subject_id }}</small>
                    </td>
                    <td>
                        <ul v-if="activity.changes.length" class="list-unstyled mb-0 small">
                            <li v-for="change in activity.changes" :key="change.attribute">
                                <strong>{{ change.attribute }}:</strong>
                                {{ show(change.old) }} → {{ show(change.new) }}
                            </li>
                        </ul>
                        <ul v-else-if="Object.keys(activity.properties).length" class="list-unstyled mb-0 small">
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
