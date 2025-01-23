<script setup>
import Layout from '~Layouts/Central.vue';
import TenantForm from './TenantForm.vue';
import { computed } from 'vue';
import { usePage, useForm } from '@inertiajs/vue3';

const page = usePage();
const errors = computed(() => page.props.errors);

defineProps({ app_key: String });

const form = useForm({
    domain: null,
    tenancy_db_name: null,
    tenancy_db_username: null,
    tenancy_db_password: null,
    tenancy_db_host: null,
    tenancy_db_port: null,
    nombre: null,
    departamento: null,
    nit: null,
    lema: null,
    imagen: null,
    direccion: null,
    entidad: null,
    correo: null,
    pagina: null,
    telefono: null,
    cuentaBanco: null,
    pasarela_pago: null,
    wompi_public_key: null,
    wompi_private_key: null,
    wompi_events_secret: null,
    wompi_integrity_secret: null,
    wompi_public_key_local: null,
    wompi_private_key_local: null,
    wompi_events_secret_local: null,
    wompi_integrity_secret_local: null,
    ecollect_api_key: null,
    ecollect_entity_code: null,
    ecollect_service_code: null,
    nuvei_api_key: null,
    nuvei_api_login: null,
});
</script>

<template>
    <Layout title="Crear Tenant">
        <TenantForm :form @submit="form.post(route('tenants.store', { app_key }))" />
    </Layout>
</template>
