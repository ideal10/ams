<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/counter/tailwind/layouts/Default.vue';
import PageContainer from '@/counter/tailwind/components/PageContainer.vue';
import AppCard from '@/counter/tailwind/components/AppCard.vue';
import BackLink from '@/counter/tailwind/components/BackLink.vue';
import { index, storeRegistration } from '@/actions/App/Counter/Http/Controllers/Page/IcaTax/IcaTaxPortalController';
import { useIcaRegistrationForm } from '@/counter/composables/useIcaRegistrationForm';
import type { IcaPortalOption } from '@/counter/types/IcaTax';

const props = defineProps<{
    identificationTypes: IcaPortalOption[];
    personTypes: IcaPortalOption[];
    regimes: IcaPortalOption[];
    activities: { id: number; code: string; name: string }[];
    roles: IcaPortalOption[];
}>();

const { form, isLegal, errors, submit } = useIcaRegistrationForm(props, storeRegistration.url());
</script>

<template>
    <Layout title="Inscripción en industria y comercio">
        <PageContainer narrow>
            <div class="tw:mb-3"><BackLink :href="index().url">Industria y Comercio</BackLink></div>
            <h1 class="ct-heading tw:mb-2">Solicitar inscripción</h1>
            <p class="ct-lead tw:mb-6">La tesorería revisa la solicitud; al aprobarla queda inscrito y vinculado para declarar en línea.</p>

            <form novalidate @submit.prevent="submit">
                <AppCard title="Contribuyente" icon="person-vcard">
                    <div class="tw:grid tw:gap-3 tw:md:grid-cols-12">
                        <div class="tw:md:col-span-6">
                            <label class="ct-label" for="person_type">Tipo de persona</label>
                            <select id="person_type" v-model="form.party.person_type" class="ct-input">
                                <option v-for="option in personTypes" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </div>
                        <div class="tw:md:col-span-6">
                            <label class="ct-label" for="identification_type">Tipo de documento</label>
                            <select id="identification_type" v-model="form.party.identification_type" class="ct-input" :class="{ 'ct-input-invalid': errors['party.identification_type'] }">
                                <option v-for="option in identificationTypes" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </div>
                        <div class="tw:md:col-span-6">
                            <label class="ct-label" for="identification_number">Número de documento</label>
                            <input id="identification_number" v-model="form.identification_number" class="ct-input" :class="{ 'ct-input-invalid': errors.identification_number }">
                            <div v-if="errors.identification_number" class="ct-field-error">{{ errors.identification_number }}</div>
                        </div>
                        <div v-if="isLegal" class="tw:md:col-span-6">
                            <label class="ct-label" for="business_name">Razón social</label>
                            <input id="business_name" v-model="form.party.business_name" class="ct-input" :class="{ 'ct-input-invalid': errors['party.business_name'] }">
                            <div v-if="errors['party.business_name']" class="ct-field-error">{{ errors['party.business_name'] }}</div>
                        </div>
                        <template v-else>
                            <div class="tw:md:col-span-3">
                                <label class="ct-label" for="first_name">Primer nombre</label>
                                <input id="first_name" v-model="form.party.first_name" class="ct-input" :class="{ 'ct-input-invalid': errors['party.first_name'] }">
                            </div>
                            <div class="tw:md:col-span-3">
                                <label class="ct-label" for="first_surname">Primer apellido</label>
                                <input id="first_surname" v-model="form.party.first_surname" class="ct-input" :class="{ 'ct-input-invalid': errors['party.first_surname'] }">
                            </div>
                        </template>
                        <div class="tw:md:col-span-6">
                            <label class="ct-label" for="address">Dirección</label>
                            <input id="address" v-model="form.party.address" class="ct-input" :class="{ 'ct-input-invalid': errors['party.address'] }">
                        </div>
                        <div class="tw:md:col-span-6">
                            <label class="ct-label" for="email">Correo electrónico</label>
                            <input id="email" v-model="form.party.email" type="email" class="ct-input" :class="{ 'ct-input-invalid': errors['party.email'] }">
                        </div>
                        <div class="tw:md:col-span-4">
                            <label class="ct-label" for="phone">Teléfono</label>
                            <input id="phone" v-model="form.party.mobile_phone" class="ct-input">
                        </div>
                        <div class="tw:md:col-span-4">
                            <label class="ct-label" for="department_code">Departamento (DANE)</label>
                            <input id="department_code" v-model="form.party.department_code" maxlength="2" class="ct-input" :class="{ 'ct-input-invalid': errors['party.department_code'] }">
                        </div>
                        <div class="tw:md:col-span-4">
                            <label class="ct-label" for="municipality_code">Municipio (DANE)</label>
                            <input id="municipality_code" v-model="form.party.municipality_code" maxlength="3" class="ct-input" :class="{ 'ct-input-invalid': errors['party.municipality_code'] }">
                        </div>
                    </div>
                </AppCard>

                <AppCard title="Actividad" icon="shop" class="tw:mt-6">
                    <div class="tw:grid tw:gap-3 tw:md:grid-cols-12">
                        <div class="tw:md:col-span-6">
                            <label class="ct-label" for="commercial_name">Nombre comercial</label>
                            <input id="commercial_name" v-model="form.commercial_name" class="ct-input">
                        </div>
                        <div class="tw:md:col-span-6">
                            <label class="ct-label" for="regime">Régimen</label>
                            <select id="regime" v-model="form.regime" class="ct-input">
                                <option v-for="option in regimes" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </div>
                        <div class="tw:md:col-span-6">
                            <label class="ct-label" for="establishment_name">Establecimiento principal</label>
                            <input id="establishment_name" v-model="form.establishment.name" class="ct-input" :class="{ 'ct-input-invalid': errors['establishment.name'] }">
                        </div>
                        <div class="tw:md:col-span-6">
                            <label class="ct-label" for="registered_on">Inicio de actividades</label>
                            <input id="registered_on" v-model="form.registered_on" type="date" class="ct-input" :class="{ 'ct-input-invalid': errors.registered_on }">
                        </div>
                        <div class="tw:md:col-span-12">
                            <label class="ct-label" for="activity">Actividad económica (CIIU)</label>
                            <select id="activity" v-model="form.activities[0]" class="ct-input" :class="{ 'ct-input-invalid': errors.activities }">
                                <option v-for="activity in activities" :key="activity.id" :value="activity.id">{{ activity.code }} — {{ activity.name }}</option>
                            </select>
                        </div>
                        <div class="tw:md:col-span-6">
                            <label class="ct-label" for="role">Usted es</label>
                            <select id="role" v-model="form.role" class="ct-input">
                                <option v-for="option in roles" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </div>
                    </div>
                </AppCard>

                <div v-if="Object.keys(form.errors).length" class="tw:mt-6 tw:rounded-lg tw:bg-red-50 tw:p-3 tw:text-sm tw:text-red-700">Revise los datos marcados.</div>
                <button type="submit" class="ct-btn ct-btn-primary tw:py-2.5 tw:w-full tw:mt-6" :disabled="form.processing">Enviar solicitud</button>
            </form>
        </PageContainer>
    </Layout>
</template>
