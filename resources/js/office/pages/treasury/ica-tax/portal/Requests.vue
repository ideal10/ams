<script setup lang="ts">
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiButton, UiCheckbox, UiInput, UiSegmented } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { approve, reject, requests as requestsRoute } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaPortalAdminController';
import { show as showTaxpayer } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaTaxpayerController';
import type { IcaOption } from '@/office/types/treasury/IcaTax';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

interface RequestRow {
    id: string;
    identification: string;
    name: string;
    role: string;
    requested_by: { name: string; email: string };
    commercial_name: string | null;
    establishment: string | null;
    activities: string[];
    party: Record<string, string | null>;
    status: string;
    status_label: string;
    taxpayer_id: string | null;
    review_note: string | null;
    created_at: string;
}

const props = defineProps<{
    requests: LengthAwarePaginator<RequestRow>;
    status: string;
    statuses: IcaOption[];
}>();

const { can } = usePermissions();

const flags = reactive<Record<string, { is_withholding_agent: boolean; is_self_withholder: boolean; is_large_taxpayer: boolean; note: string }>>({});

function flagsFor(id: string) {
    flags[id] ??= { is_withholding_agent: false, is_self_withholder: false, is_large_taxpayer: false, note: '' };

    return flags[id];
}

function filter(status: string | number): void {
    router.get(requestsRoute({ query: { status: String(status) } }).url, {}, { preserveState: true });
}

function approveRequest(row: RequestRow): void {
    const { note: _note, ...values } = flagsFor(row.id);
    router.post(approve(row.id).url, values);
}

function rejectRequest(row: RequestRow): void {
    router.post(reject(row.id).url, { note: flagsFor(row.id).note }, { preserveScroll: true });
}
</script>

<template>
    <Layout title="Solicitudes de inscripción del portal">
        <p class="text-note text-muted">
            Quien se inscribe en el portal en línea queda aquí hasta que la tesorería revise los datos.
            Aprobar inscribe al contribuyente (también en los terceros de Financiero) y vincula al solicitante como su representante.
        </p>

        <div>
            <UiSegmented :model-value="props.status" :options="statuses" aria-label="Estado de la solicitud" @update:model-value="filter($event as string | number)"></UiSegmented>
        </div>

        <ResourceTable :paginator="requests" empty-title="Sin solicitudes.">
            <template #headers>
                <th>Solicitud</th>
                <th>Datos</th>
                <th>Solicitante</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="row in items" :key="row.id">
                    <td>
                        <div class="font-semibold">{{ row.identification }} — {{ row.name }}</div>
                        <div class="text-note text-muted">{{ row.created_at }} · {{ row.status_label }}</div>
                        <div v-if="row.review_note" class="text-note">Motivo: {{ row.review_note }}</div>
                    </td>
                    <td class="text-note">
                        <div v-if="row.commercial_name">Nombre comercial: {{ row.commercial_name }}</div>
                        <div v-if="row.establishment">Establecimiento: {{ row.establishment }}</div>
                        <div v-if="row.party.address">Dirección: {{ row.party.address }}</div>
                        <div v-if="row.party.email">Correo: {{ row.party.email }}</div>
                        <div v-for="activity in row.activities" :key="activity">{{ activity }}</div>
                    </td>
                    <td class="text-note">{{ row.requested_by.name }}<br>{{ row.requested_by.email }}<br>{{ row.role }}</td>
                    <td class="min-w-64">
                        <UiButton v-if="row.taxpayer_id" size="sm" :href="showTaxpayer(row.taxpayer_id).url">Ver contribuyente</UiButton>
                        <div v-else-if="row.status === 'pending' && can('treasury.ica_portal.manage')" class="flex flex-col gap-2">
                            <div class="flex flex-wrap gap-x-3">
                                <UiCheckbox v-model="flagsFor(row.id).is_withholding_agent" label="Agente retenedor"></UiCheckbox>
                                <UiCheckbox v-model="flagsFor(row.id).is_self_withholder" label="Autorretenedor"></UiCheckbox>
                                <UiCheckbox v-model="flagsFor(row.id).is_large_taxpayer" label="Gran contribuyente"></UiCheckbox>
                            </div>
                            <div>
                                <UiButton variant="primary" size="sm" @click="approveRequest(row)">Aprobar e inscribir</UiButton>
                            </div>
                            <div class="flex items-center gap-1">
                                <UiInput v-model="flagsFor(row.id).note" placeholder="Motivo del rechazo" aria-label="Motivo del rechazo" class="flex-1"></UiInput>
                                <UiButton variant="danger-outline" size="sm" :disabled="!flagsFor(row.id).note" @click="rejectRequest(row)">Rechazar</UiButton>
                            </div>
                        </div>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
