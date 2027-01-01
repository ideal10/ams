<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { UiBadge, UiButton, UiCheckbox, UiFormGrid, UiInput, UiPanel, UiSelect, UiTable, confirm, type UiColumn } from '@ideal10/stylebook';
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Layout from '@/office/layouts/PropertyTax.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { index, update } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaTaxpayerController';
import { create as createDeclaration, show as showDeclaration } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaDeclarationController';
import { accessCode, revoke } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaPortalAdminController';
import { formatCurrency as formatNumericCurrency } from '@/shared/formatting/numbers';

/** Amounts arrive as decimal strings from the server. */
const formatCurrency = (value: string | number | null | undefined): string => formatNumericCurrency(value as Intl.StringNumericLiteral);
import type { IcaOption, IcaTaxpayerRow } from '@/office/types/treasury/IcaTax';

interface TaxpayerDetail extends IcaTaxpayerRow {
    is_withholding_agent: boolean;
    is_self_withholder: boolean;
    is_large_taxpayer: boolean;
    cancelled_on: string | null;
    establishments: {
        id: string;
        name: string;
        address: string | null;
        has_signs: boolean;
        is_main: boolean;
        opened_on: string | null;
        closed_on: string | null;
        activities: { code: string; name: string; is_primary: boolean }[];
    }[];
    declarations: { id: string; number: number | null; version: number; form_type: string; fiscal_year: number; period: number | null; status_label: string; total_payable: string }[];
    representations: { id: number; name: string; email: string; role: string; verified_by: string; approved_at: string | null; revoked_at: string | null }[];
}

const props = defineProps<{
    taxpayer: TaxpayerDetail;
    statuses: IcaOption[];
    regimes: IcaOption[];
}>();

const { can } = usePermissions();

function issueAccessCode() {
    router.post(accessCode(props.taxpayer.id).url, {}, { preserveScroll: true });
}

async function revokeRepresentation(id: number) {
    if (await confirm({ title: '¿Desvincular a este representante del portal?', tone: 'danger', confirmText: 'Desvincular' })) {
        router.post(revoke(id).url, {}, { preserveScroll: true });
    }
}

const form = useForm({
    registration_number: props.taxpayer.registration_number ?? '',
    commercial_name: props.taxpayer.commercial_name ?? '',
    regime: props.taxpayer.regime,
    status: props.taxpayer.status,
    is_withholding_agent: props.taxpayer.is_withholding_agent,
    is_self_withholder: props.taxpayer.is_self_withholder,
    is_large_taxpayer: props.taxpayer.is_large_taxpayer,
    cancelled_on: props.taxpayer.cancelled_on ?? '',
});

const establishmentColumns: UiColumn[] = [
    { key: 'name', label: 'Nombre' },
    { key: 'address', label: 'Dirección' },
    { key: 'activities', label: 'Actividades' },
    { key: 'has_signs', label: 'Avisos' },
    { key: 'opened_on', label: 'Abierto' },
];
const declarationColumns: UiColumn[] = [
    { key: 'number', label: 'Número' },
    { key: 'form_type', label: 'Formulario' },
    { key: 'period', label: 'Año / periodo' },
    { key: 'status_label', label: 'Estado' },
    { key: 'total_payable', label: 'Total', align: 'right' },
    { key: 'actions', label: '', align: 'right' },
];
const representationColumns: UiColumn[] = [
    { key: 'name', label: 'Usuario' },
    { key: 'role', label: 'Calidad' },
    { key: 'verified_by', label: 'Verificado por' },
    { key: 'approved_at', label: 'Desde' },
    { key: 'actions', label: '', align: 'right' },
];
</script>

<template>
    <Layout :title="`${taxpayer.identification_number} — ${taxpayer.name}`">
        <template #actions>
            <ActionButtons :back-href="index().url">
                <ActionBarLink v-if="can('treasury.ica_declarations.create') && taxpayer.status === 'active'" label="Nueva declaración" icon="add" :href="createDeclaration({ query: { taxpayer: taxpayer.id } }).url"></ActionBarLink>
            </ActionButtons>
        </template>

        <UiPanel>
            <form class="flex flex-col gap-3" @submit.prevent="form.patch(update.url(taxpayer.id))">
                <UiFormGrid :columns="4">
                    <UiInput id="registration_number" v-model="form.registration_number" label="Matrícula (RIT)" :error="form.errors.registration_number" :disabled="!can('treasury.ica_taxpayers.manage')"></UiInput>
                    <UiInput id="commercial_name" v-model="form.commercial_name" label="Nombre comercial" :disabled="!can('treasury.ica_taxpayers.manage')"></UiInput>
                    <UiSelect id="regime" v-model="form.regime" :options="regimes" label="Régimen" :disabled="!can('treasury.ica_taxpayers.manage')"></UiSelect>
                    <UiSelect id="status" v-model="form.status" :options="statuses" label="Estado" :disabled="!can('treasury.ica_taxpayers.manage')"></UiSelect>
                    <UiInput v-if="form.status === 'cancelled'" id="cancelled_on" v-model="form.cancelled_on" type="date" label="Cancelado el" :error="form.errors.cancelled_on"></UiInput>
                    <div class="ui-span-full flex flex-wrap gap-3">
                        <UiCheckbox v-model="form.is_withholding_agent" label="Agente retenedor" :disabled="!can('treasury.ica_taxpayers.manage')"></UiCheckbox>
                        <UiCheckbox v-model="form.is_self_withholder" label="Autorretenedor" :disabled="!can('treasury.ica_taxpayers.manage')"></UiCheckbox>
                        <UiCheckbox v-model="form.is_large_taxpayer" label="Gran contribuyente" :disabled="!can('treasury.ica_taxpayers.manage')"></UiCheckbox>
                    </div>
                    <div v-if="can('treasury.ica_taxpayers.manage')" class="ui-span-full">
                        <UiButton type="submit" variant="primary" :disabled="form.processing || !form.isDirty">Guardar</UiButton>
                    </div>
                </UiFormGrid>
            </form>
        </UiPanel>

        <UiPanel title="Establecimientos" flush>
            <UiTable :columns="establishmentColumns" :rows="taxpayer.establishments">
                <template #cell-name="{ row }">{{ row.name }}<UiBadge v-if="row.is_main" label="Principal" class="ml-1"></UiBadge></template>
                <template #cell-address="{ row }">{{ row.address ?? '—' }}</template>
                <template #cell-activities="{ row }">
                    <div v-for="activity in row.activities" :key="activity.code">{{ activity.code }} — {{ activity.name }}<span v-if="activity.is_primary"> (principal)</span></div>
                    <template v-if="!row.activities.length">—</template>
                </template>
                <template #cell-has_signs="{ row }">{{ row.has_signs ? 'Sí' : 'No' }}</template>
                <template #cell-opened_on="{ row }">{{ row.opened_on ?? '—' }}<span v-if="row.closed_on"> a {{ row.closed_on }}</span></template>
            </UiTable>
        </UiPanel>

        <UiPanel title="Declaraciones" flush>
            <UiTable :columns="declarationColumns" :rows="taxpayer.declarations" empty="Sin declaraciones en AMS.">
                <template #cell-number="{ row }">{{ row.number ?? '—' }} <span class="text-note text-muted">v{{ row.version }}</span></template>
                <template #cell-period="{ row }">{{ row.fiscal_year }}<span v-if="row.period"> / {{ row.period }}</span></template>
                <template #cell-total_payable="{ row }">{{ formatCurrency(row.total_payable) }}</template>
                <template #cell-actions="{ row }"><UiButton size="sm" :href="showDeclaration(row.id).url">Ver</UiButton></template>
            </UiTable>
        </UiPanel>

        <UiPanel title="Representantes en el portal" flush>
            <template v-if="can('treasury.ica_portal.manage')" #actions>
                <UiButton size="sm" @click="issueAccessCode">Generar código de acceso</UiButton>
            </template>
            <p class="px-3 py-2 text-note text-muted">Con el código de acceso, quien declara por el contribuyente lo vincula en el portal en línea. Generar uno nuevo anula el anterior.</p>
            <UiTable :columns="representationColumns" :rows="taxpayer.representations" empty="Nadie declara por este contribuyente en el portal.">
                <template #cell-name="{ row }"><span :class="{ 'text-muted': row.revoked_at }">{{ row.name }} <span class="text-note text-muted">{{ row.email }}</span></span></template>
                <template #cell-approved_at="{ row }">{{ row.approved_at ?? '—' }}<span v-if="row.revoked_at"> (desvinculado {{ row.revoked_at }})</span></template>
                <template #cell-actions="{ row }">
                    <UiButton v-if="can('treasury.ica_portal.manage') && !row.revoked_at" variant="danger-outline" size="sm" @click="revokeRepresentation(row.id)">Desvincular</UiButton>
                </template>
            </UiTable>
        </UiPanel>
    </Layout>
</template>
