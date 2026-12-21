<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import Layout from '@/counter/layouts/Default.vue';
import PageContainer from '@/counter/components/PageContainer.vue';
import AppCard from '@/counter/components/AppCard.vue';
import BackLink from '@/counter/components/BackLink.vue';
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
            <div class="mb-3"><BackLink :href="index().url">Industria y Comercio</BackLink></div>
            <h1 class="heading-section mb-2">Solicitar inscripción</h1>
            <p class="lead-pub mb-4">La tesorería revisa la solicitud; al aprobarla queda inscrito y vinculado para declarar en línea.</p>

            <form novalidate @submit.prevent="submit">
                <AppCard title="Contribuyente" icon="person-vcard">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small" for="person_type">Tipo de persona</label>
                            <select id="person_type" v-model="form.party.person_type" class="form-select">
                                <option v-for="option in personTypes" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="identification_type">Tipo de documento</label>
                            <select id="identification_type" v-model="form.party.identification_type" class="form-select" :class="{ 'is-invalid': errors['party.identification_type'] }">
                                <option v-for="option in identificationTypes" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="identification_number">Número de documento</label>
                            <input id="identification_number" v-model="form.identification_number" class="form-control" :class="{ 'is-invalid': errors.identification_number }">
                            <div v-if="errors.identification_number" class="invalid-feedback">{{ errors.identification_number }}</div>
                        </div>
                        <div v-if="isLegal" class="col-md-6">
                            <label class="form-label small" for="business_name">Razón social</label>
                            <input id="business_name" v-model="form.party.business_name" class="form-control" :class="{ 'is-invalid': errors['party.business_name'] }">
                            <div v-if="errors['party.business_name']" class="invalid-feedback">{{ errors['party.business_name'] }}</div>
                        </div>
                        <template v-else>
                            <div class="col-md-3">
                                <label class="form-label small" for="first_name">Primer nombre</label>
                                <input id="first_name" v-model="form.party.first_name" class="form-control" :class="{ 'is-invalid': errors['party.first_name'] }">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small" for="first_surname">Primer apellido</label>
                                <input id="first_surname" v-model="form.party.first_surname" class="form-control" :class="{ 'is-invalid': errors['party.first_surname'] }">
                            </div>
                        </template>
                        <div class="col-md-6">
                            <label class="form-label small" for="address">Dirección</label>
                            <input id="address" v-model="form.party.address" class="form-control" :class="{ 'is-invalid': errors['party.address'] }">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="email">Correo electrónico</label>
                            <input id="email" v-model="form.party.email" type="email" class="form-control" :class="{ 'is-invalid': errors['party.email'] }">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small" for="phone">Teléfono</label>
                            <input id="phone" v-model="form.party.mobile_phone" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small" for="department_code">Departamento (DANE)</label>
                            <input id="department_code" v-model="form.party.department_code" maxlength="2" class="form-control" :class="{ 'is-invalid': errors['party.department_code'] }">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small" for="municipality_code">Municipio (DANE)</label>
                            <input id="municipality_code" v-model="form.party.municipality_code" maxlength="3" class="form-control" :class="{ 'is-invalid': errors['party.municipality_code'] }">
                        </div>
                    </div>
                </AppCard>

                <AppCard title="Actividad" icon="shop" class="mt-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small" for="commercial_name">Nombre comercial</label>
                            <input id="commercial_name" v-model="form.commercial_name" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="regime">Régimen</label>
                            <select id="regime" v-model="form.regime" class="form-select">
                                <option v-for="option in regimes" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="establishment_name">Establecimiento principal</label>
                            <input id="establishment_name" v-model="form.establishment.name" class="form-control" :class="{ 'is-invalid': errors['establishment.name'] }">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="registered_on">Inicio de actividades</label>
                            <input id="registered_on" v-model="form.registered_on" type="date" class="form-control" :class="{ 'is-invalid': errors.registered_on }">
                        </div>
                        <div class="col-12">
                            <label class="form-label small" for="activity">Actividad económica (CIIU)</label>
                            <select id="activity" v-model="form.activities[0]" class="form-select" :class="{ 'is-invalid': errors.activities }">
                                <option v-for="activity in activities" :key="activity.id" :value="activity.id">{{ activity.code }} — {{ activity.name }}</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small" for="role">Usted es</label>
                            <select id="role" v-model="form.role" class="form-select">
                                <option v-for="option in roles" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </div>
                    </div>
                </AppCard>

                <div v-if="Object.keys(form.errors).length" class="alert alert-danger small mt-4">Revise los datos marcados.</div>
                <button type="submit" class="btn btn-emerald btn-lg w-100 mt-4" :disabled="form.processing">Enviar solicitud</button>
            </form>
        </PageContainer>
    </Layout>
</template>
