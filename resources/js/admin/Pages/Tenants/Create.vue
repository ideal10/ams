<script setup>
import { computed } from 'vue';
import { usePage, useForm } from '@inertiajs/vue3';
import Layout from '@/admin/Layouts/Default.vue';
import NavButtons from '@/shared/Components/NavButtons.vue';
import TenantForm from './TenantForm.vue';

const page = usePage();
const errors = computed(() => page.props.errors);

defineProps({ app_key: String });

const form = useForm({
    domain: null,
    financiero_db: {
        database: null,
        username: null,
        password: null,
    },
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
        <div class="p-4">
            <h2>Crear Tenant</h2>

            <hr>

            <NavButtons enable-save @save="form.post(route('admin.tenants.store', { app_key }))"></NavButtons>

            <TenantForm :form />
        </div>
    </Layout>
</template>
