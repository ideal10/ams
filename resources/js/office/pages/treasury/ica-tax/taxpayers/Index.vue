<script setup lang="ts">
import { ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import { UiButton, UiCheckbox, UiField, UiFormGrid, UiInput, UiPanel, UiSelect } from '@ideal10/stylebook';
import ActionBarButton from '@/shared/components/ActionBarButton.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Layout from '@/office/layouts/PropertyTax.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import { usePermissions } from '@/office/composables/usePermissions';
import { lookup, show, store } from '@/actions/App/Office/Http/Controllers/Treasury/IcaTax/IcaTaxpayerController';
import { today } from '@/shared/formatting/dates';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { IcaOption, IcaPartyForm, IcaTaxpayerLookup, IcaTaxpayerRow } from '@/office/types/treasury/IcaTax';

defineProps<{
    taxpayers: LengthAwarePaginator<IcaTaxpayerRow>;
    statuses: IcaOption[];
    regimes: IcaOption[];
    activities: { id: number; code: string; name: string }[];
    identificationTypes: IcaOption[];
    personTypes: IcaOption[];
}>();

const { can } = usePermissions();
const { state } = useTableState({ search: undefined, status: undefined });
const registering = ref(false);

const emptyParty = (): IcaPartyForm => ({
    identification_type: 'nit',
    person_type: 'legal',
    name: '',
    business_name: '',
    first_name: '',
    middle_name: '',
    first_surname: '',
    second_surname: '',
    address: '',
    email: '',
    phone: '',
    mobile_phone: '',
    department_code: '',
    municipality_code: '',
    tax_regime: '',
});

const found = ref<IcaTaxpayerLookup | null>(null);
const lookupError = ref<string | null>(null);

const form = useForm({
    identification_number: '',
    party: emptyParty(),
    registration_number: '',
    commercial_name: '',
    regime: 'ordinary',
    is_withholding_agent: false,
    is_self_withholder: false,
    is_large_taxpayer: false,
    registered_on: today(),
    establishment: { name: '', address: '', has_signs: false },
    activities: [] as number[],
});

/**
 * Brings what AMS or Financiero already has for the number, so staff only
 * completes what Financiero's third-party rules still miss.
 */
async function lookUp(): Promise<void> {
    if (!form.identification_number) {
        return;
    }

    const response = await fetch(lookup.url({ query: { identification_number: form.identification_number } }), { headers: { Accept: 'application/json' } });
    const body = await response.json();

    if (!response.ok) {
        lookupError.value = body.message ?? 'No se pudo consultar la identificación.';
        found.value = null;

        return;
    }

    lookupError.value = null;
    found.value = body as IcaTaxpayerLookup;
    const known = Object.fromEntries(Object.entries(found.value.party ?? {}).filter(([, value]) => value !== null));
    form.party = { ...emptyParty(), ...known };
}
</script>

<template>
    <Layout title="Contribuyentes de industria y comercio">
        <template #actions>
            <ActionButtons>
                <ActionBarButton v-if="can('treasury.ica_taxpayers.manage')" label="Inscribir contribuyente" icon="add" @click="registering = !registering"></ActionBarButton>
            </ActionButtons>
        </template>

        <UiPanel v-if="registering">
            <form class="flex flex-col gap-3" @submit.prevent="form.post(store.url())">
                <p class="text-note text-muted">Consulte la identificación: si AMS o Financiero ya tienen el tercero, se trae su información. Financiero exige dirección, departamento, municipio, correo y régimen; lo que se escriba aquí se guarda en Terceros.</p>
                <UiFormGrid :columns="4">
                    <div>
                        <UiInput id="identification_number" v-model="form.identification_number" label="Identificación" :error="form.errors.identification_number || lookupError || ''" @keydown.enter.prevent="lookUp">
                            <template #after><UiButton @click="lookUp">Consultar</UiButton></template>
                        </UiInput>
                        <div v-if="found?.registered_taxpayer_id" class="text-note text-danger-text">Ya está inscrito. <Link :href="show(found.registered_taxpayer_id).url" class="underline">Ver contribuyente</Link></div>
                        <div v-else-if="found" class="text-note text-muted">{{ found.source === 'financiero' ? 'Tercero encontrado en Financiero.' : found.source === 'ams' ? 'Tercero encontrado en AMS.' : 'Tercero nuevo: complete sus datos.' }}</div>
                    </div>
                    <UiSelect id="party_identification_type" v-model="form.party.identification_type" :options="identificationTypes" label="Tipo de documento" :error="form.errors['party.identification_type']"></UiSelect>
                    <UiSelect id="party_person_type" v-model="form.party.person_type" :options="personTypes" label="Tipo de persona"></UiSelect>
                    <UiInput id="party_tax_regime" v-model="form.party.tax_regime" label="Régimen tributario (código en Financiero)" inputmode="numeric" :error="form.errors['party.tax_regime']"></UiInput>
                    <UiInput v-if="form.party.person_type === 'legal'" id="party_business_name" v-model="form.party.business_name" label="Razón social" class="ui-span-2" :error="form.errors['party.business_name']"></UiInput>
                    <template v-else>
                        <UiInput id="party_first_name" v-model="form.party.first_name" label="Primer nombre" :error="form.errors['party.first_name']"></UiInput>
                        <UiInput id="party_middle_name" v-model="form.party.middle_name" label="Segundo nombre"></UiInput>
                        <UiInput id="party_first_surname" v-model="form.party.first_surname" label="Primer apellido" :error="form.errors['party.first_surname']"></UiInput>
                        <UiInput id="party_second_surname" v-model="form.party.second_surname" label="Segundo apellido"></UiInput>
                    </template>
                    <UiInput id="party_address" v-model="form.party.address" label="Dirección de notificación" class="ui-span-2" :error="form.errors['party.address']"></UiInput>
                    <UiInput id="party_department_code" v-model="form.party.department_code" label="Departamento (DANE)" maxlength="2" inputmode="numeric" :error="form.errors['party.department_code']"></UiInput>
                    <UiInput id="party_municipality_code" v-model="form.party.municipality_code" label="Municipio (DANE)" maxlength="3" inputmode="numeric" :error="form.errors['party.municipality_code']"></UiInput>
                    <UiInput id="party_email" v-model="form.party.email" type="email" label="Correo electrónico" class="ui-span-2" :error="form.errors['party.email']"></UiInput>
                    <UiInput id="party_phone" v-model="form.party.phone" label="Teléfono"></UiInput>
                    <UiInput id="party_mobile_phone" v-model="form.party.mobile_phone" label="Celular"></UiInput>
                    <UiInput id="registration_number" v-model="form.registration_number" label="Matrícula (RIT)" :error="form.errors.registration_number"></UiInput>
                    <UiInput id="commercial_name" v-model="form.commercial_name" label="Nombre comercial"></UiInput>
                    <UiSelect id="regime" v-model="form.regime" :options="regimes" label="Régimen"></UiSelect>
                    <UiInput id="registered_on" v-model="form.registered_on" type="date" label="Fecha de inscripción"></UiInput>
                    <UiInput id="establishment_name" v-model="form.establishment.name" label="Establecimiento principal" class="ui-span-2" :error="form.errors['establishment.name']"></UiInput>
                    <UiInput id="establishment_address" v-model="form.establishment.address" label="Dirección" class="ui-span-2"></UiInput>
                    <UiField class="ui-span-full" label="Actividades (la primera es la principal)" :error="form.errors.activities">
                        <div class="grid max-h-40 gap-0.5 overflow-y-auto rounded-control border border-line p-2 sm:grid-cols-2">
                            <UiCheckbox v-for="activity in activities" :key="activity.id" v-model="form.activities" :value="activity.id" :label="`${activity.code} — ${activity.name}`"></UiCheckbox>
                        </div>
                    </UiField>
                    <div class="ui-span-full flex flex-wrap gap-3">
                        <UiCheckbox v-model="form.establishment.has_signs" label="Tiene avisos y tableros"></UiCheckbox>
                        <UiCheckbox v-model="form.is_withholding_agent" label="Agente retenedor"></UiCheckbox>
                        <UiCheckbox v-model="form.is_self_withholder" label="Autorretenedor"></UiCheckbox>
                        <UiCheckbox v-model="form.is_large_taxpayer" label="Gran contribuyente"></UiCheckbox>
                    </div>
                    <div class="ui-span-full">
                        <UiButton type="submit" variant="primary" :disabled="form.processing">Inscribir</UiButton>
                    </div>
                </UiFormGrid>
            </form>
        </UiPanel>

        <ResourceFilters>
            <FilterField id="filter-search" v-model="state.search" label="Identificación, nombre o matrícula"></FilterField>
            <UiSelect
                id="filter-status"
                label="Estado"
                :model-value="state.status ?? ''"
                :options="statuses"
                placeholder="Todos"
                class="w-full sm:w-56"
                @update:model-value="state.status = $event === '' ? undefined : String($event)"
            ></UiSelect>
        </ResourceFilters>

        <ResourceTable :paginator="taxpayers" empty-title="Sin contribuyentes inscritos.">
            <template #headers>
                <th>Identificación</th>
                <th>Nombre</th>
                <th>Matrícula</th>
                <th>Régimen</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="taxpayer in items" :key="taxpayer.id">
                    <td>{{ taxpayer.identification_number }}</td>
                    <td>{{ taxpayer.name }}<div v-if="taxpayer.commercial_name" class="text-note text-muted">{{ taxpayer.commercial_name }}</div></td>
                    <td>{{ taxpayer.registration_number ?? '—' }}</td>
                    <td>{{ taxpayer.regime_label }}</td>
                    <td>{{ taxpayer.status_label }}</td>
                    <td class="text-right">
                        <UiButton size="sm" :href="show(taxpayer.id).url">Ver</UiButton>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
