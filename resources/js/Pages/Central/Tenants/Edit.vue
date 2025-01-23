<script setup>
import Layout from '~Layouts/Central.vue';
import TenantForm from './TenantForm.vue';
import { computed } from 'vue';
import { usePage, useForm } from '@inertiajs/vue3';

const page = usePage();
const errors = computed(() => page.props.errors);

const props = defineProps({ app_key: String, tenant: Object });

const form = useForm({
    domain: props.tenant.domains[0]?.domain,
    tenancy_db_name: props.tenant.tenancy_db_name,
    tenancy_db_username: props.tenant.tenancy_db_username,
    tenancy_db_password: props.tenant.tenancy_db_password,
    nombre: props.tenant.nombre,
    departamento: props.tenant.departamento,
    nit: props.tenant.nit,
    lema: props.tenant.lema,
    direccion: props.tenant.direccion,
    entidad: props.tenant.entidad,
    correo: props.tenant.correo,
    pagina: props.tenant.pagina,
    telefono: props.tenant.telefono,
    cuentaBanco: props.tenant.cuentaBanco,
    pasarela_pago: props.tenant.pasarela_pago,
    wompi_public_key: props.tenant.wompi_public_key,
    wompi_private_key: props.tenant.wompi_private_key,
    wompi_events_secret: props.tenant.wompi_events_secret,
    wompi_integrity_secret: props.tenant.wompi_integrity_secret,
    wompi_public_key_local: props.tenant.wompi_public_key_local,
    wompi_private_key_local: props.tenant.wompi_private_key_local,
    wompi_events_secret_local: props.tenant.wompi_events_secret_local,
    wompi_integrity_secret_local: props.tenant.wompi_integrity_secret_local,
    ecollect_api_key: props.tenant.ecollect_api_key,
    ecollect_entity_code: props.tenant.ecollect_entity_code,
    ecollect_service_code: props.tenant.ecollect_service_code,
    nuvei_api_key: props.tenant.nuvei_api_key,
    nuvei_api_login: props.tenant.nuvei_api_login,
    imagen: null,
});
</script>

<template>
    <Layout title="Editar Tenant">
        <TenantForm :form :tenant @submit="form.post(route('tenants.update', { tenant: tenant.id, app_key, _method: 'put' }))" />

        <!--
        <form @submit.prevent="form.post(route('tenants.update', tenant.id))">
            <div class="grid grid-cols-2 flex-wrap gap-16 mb-6">
                <div class="flex flex-col gap-6">
                    <div>
                        <h2 class="text-xl text-left">Dominios</h2>
                        <section class="border-t-2 mt-2 pt-6">
                            <div class="mb-5">
                                <label for="domain" class="block mb-2 text-sm font-medium">Dominio</label>
                                <input v-model="form.domain" type="text" id="domain" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" required>
                            </div>
                        </section>
                    </div>

                    <div>
                        <h2 class="text-xl text-left">Database</h2>
                        <section class="border-t-2 mt-2 pt-6">
                            <div class="mb-5">
                                <label for="tenancy_db_name" class="block mb-2 text-sm font-medium">DB Name</label>
                                <input v-model="form.tenancy_db_name" type="text" id="tenancy_db_name" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" required>
                            </div>
                            <div class="mb-5">
                                <label for="tenancy_db_username" class="block mb-2 text-sm font-medium">DB Username</label>
                                <input v-model="form.tenancy_db_username" type="text" id="tenancy_db_username" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" required>
                            </div>
                            <div class="mb-5">
                                <label for="tenancy_db_password" class="block mb-2 text-sm font-medium">DB Password</label>
                                <input v-model="form.tenancy_db_password" type="text" id="tenancy_db_password" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" required>
                            </div>
                            <div class="mb-5">
                                <label for="tenancy_db_host" class="block mb-2 text-sm font-medium">DB Host</label>
                                <input v-model="form.tenancy_db_host" type="text" id="tenancy_db_host" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                            </div>
                            <div class="mb-5">
                                <label for="tenancy_db_port" class="block mb-2 text-sm font-medium">DB Port</label>
                                <input v-model="form.tenancy_db_port" type="text" id="tenancy_db_port" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                            </div>
                        </section>
                    </div>

                    <div>
                        <h2 class="text-xl text-left">Parámetros Financieros</h2>
                        <section class="border-t-2 mt-2 pt-6">
                            <!--
                            <div class="mb-5">
                                <label for="bank" class="block mb-2 text-sm font-medium">Banco</label>
                                <select v-model="form.bank" id="bank" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    <option value="1">Banco de Bogotá</option>
                                    <option value="2">Banco de Occidente</option>
                                    <option value="3">Banco de la República</option>
                                    <option value="4">Banco de la República</option>
                                </select>
                            </div>
                            -->
                            <!--

                            <div class="mb-5">
                                <label for="cuentaBanco" class="block mb-2 text-sm font-medium">Cuenta Banco</label>
                                <input v-model="form.cuentaBanco" type="text" id="cuentaBanco" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                            </div>

                            <div class="mb-5">
                                <label class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Pasarela de pago</label>
                                <ul class="mb-2 flex flex-wrap text-sm font-medium text-center text-gray-500 border-b border-gray-200 dark:border-gray-700 dark:text-gray-400">
                                    <li class="me-2">
                                        <button type="button" @click="setPasarelaPagoWompi" class="inline-block p-4 rounded-t-lg" :class="{ 'text-blue-600 bg-gray-100 dark:bg-gray-800 dark:text-blue-500': form.pasarela_pago == 'wompi', 'hover:text-gray-600 hover:bg-gray-50 dark:hover:bg-gray-800 dark:hover:text-gray-300': form.pasarela_pago != 'wompi' }">Wompi</button>
                                    </li>

                                    <li class="me-2">
                                        <button type="button" @click="setPasarelaPagoEcollect" class="inline-block p-4 rounded-t-lg" :class="{ 'text-blue-600 bg-gray-100 dark:bg-gray-800 dark:text-blue-500': form.pasarela_pago == 'ecollect', 'hover:text-gray-600 hover:bg-gray-50 dark:hover:bg-gray-800 dark:hover:text-gray-300': form.pasarela_pago == 'ecollect' }">eCollect</button>
                                    </li>

                                    <li class="me-2">
                                        <button type="button" @click="setPasarelaPagoNuvei" class="inline-block p-4 rounded-t-lg" :class="{ 'text-blue-600 bg-gray-100 dark:bg-gray-800 dark:text-blue-500': form.pasarela_pago == 'nuvei', 'hover:text-gray-600 hover:bg-gray-50 dark:hover:bg-gray-800 dark:hover:text-gray-300': form.pasarela_pago != 'nuvei' }">Nuvei</button>
                                    </li>
                                </ul>

                                <div v-if="form.pasarela_pago == 'wompi'">
                                    <div class="mb-5">
                                        <label for="wompi_public_key" class="block mb-2 text-sm font-medium">Wompi Public Key</label>
                                        <input v-model="form.wompi_public_key" type="text" id="wompi_public_key" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>

                                    <div class="mb-5">
                                        <label for="wompi_private_key" class="block mb-2 text-sm font-medium">Wompi Private Key</label>
                                        <input v-model="form.wompi_private_key" type="text" id="wompi_private_key" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>

                                    <div class="mb-5">
                                        <label for="wompi_events_secret" class="block mb-2 text-sm font-medium">Wompi Events Secret</label>
                                        <input v-model="form.wompi_events_secret" type="text" id="wompi_events_secret" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>

                                    <div class="mb-5">
                                        <label for="wompi_integrity_secret" class="block mb-2 text-sm font-medium">Wompi Integrity Secret</label>
                                        <input v-model="form.wompi_integrity_secret" type="text" id="wompi_integrity_secret" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>

                                    <div class="mb-5">
                                        <label for="wompi_public_key_local" class="block mb-2 text-sm font-medium">Wompi Public Key Local</label>
                                        <input v-model="form.wompi_public_key_local" type="text" id="wompi_public_key_local" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>

                                    <div class="mb-5">
                                        <label for="wompi_private_key_local" class="block mb-2 text-sm font-medium">Wompi Private Key Local</label>
                                        <input v-model="form.wompi_private_key_local" type="text" id="wompi_private_key_local" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>

                                    <div class="mb-5">
                                        <label for="wompi_events_secret_local" class="block mb-2 text-sm font-medium">Wompi Events Secret Local</label>
                                        <input v-model="form.wompi_events_secret_local" type="text" id="wompi_events_secret_local" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>

                                    <div class="mb-5">
                                        <label for="wompi_integrity_secret_local" class="block mb-2 text-sm font-medium">Wompi Integrity Secret Local</label>
                                        <input v-model="form.wompi_integrity_secret_local" type="text" id="wompi_integrity_secret_local" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>
                                </div>

                                <div v-else-if="form.pasarela_pago == 'ecollect'">
                                    <div class="mb-5">
                                        <label for="ecollect_api_key" class="block mb-2 text-sm font-medium">eCollect API Key</label>
                                        <input v-model="form.ecollect_api_key" type="text" id="ecollect_api_key" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>

                                    <div class="mb-5">
                                        <label for="ecollect_entity_code" class="block mb-2 text-sm font-medium">eCollect Entity Code</label>
                                        <input v-model="form.ecollect_entity_code" type="text" id="ecollect_entity_code" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>

                                    <div class="mb-5">
                                        <label for="ecollect_service_code" class="block mb-2 text-sm font-medium">eCollect Service Code</label>
                                        <input v-model="form.ecollect_service_code" type="text" id="ecollect_service_code" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>
                                </div>

                                <div v-else-if="form.pasarela_pago == 'nuvei'">
                                    <div class="mb-5">
                                        <label for="nuvei_api_key" class="block mb-2 text-sm font-medium">Nuvei API Key</label>
                                        <input v-model="form.nuvei_api_key" type="text" id="nuvei_api_key" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>

                                    <div class="mb-5">
                                        <label for="nuvei_api_login" class="block mb-2 text-sm font-medium">Nuvei API Login</label>
                                        <input v-model="form.nuvei_api_login" type="text" id="nuvei_api_login" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                                    </div>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>

                <div>
                    <h2 class="text-xl text-left">Datos Generales Entidad</h2>
                    <section class="border-t-2 mt-2 pt-6">
                        <div class="mb-5">
                            <label for="nombre" class="block mb-2 text-sm font-medium">Nombre</label>
                            <input v-model="form.nombre" type="text" id="nombre" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" required>
                        </div>

                        <div class="mb-5">
                            <label for="departamento" class="block mb-2 text-sm font-medium">Departamento</label>
                            <input v-model="form.departamento" type="text" id="departamento" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" required>
                        </div>

                        <div class="mb-5">
                            <label for="entidad" class="block mb-2 text-sm font-medium">Entidad</label>
                            <input v-model="form.entidad" type="text" id="entidad" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" required>
                        </div>

                        <div class="mb-5">
                            <label for="lema" class="block mb-2 text-sm font-medium">Lema</label>
                            <input v-model="form.lema" type="text" id="lema" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" required>
                        </div>

                        <div class="mb-5">
                            <label for="nit" class="block mb-2 text-sm font-medium">NIT</label>
                            <input v-model="form.nit" type="text" id="nit" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500" required>
                        </div>

                        <div class="mb-5">
                            <label for="direccion" class="block mb-2 text-sm font-medium">Direccion</label>
                            <input v-model="form.direccion" type="text" id="direccion" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                        </div>

                        <div class="mb-5">
                            <label for="correo" class="block mb-2 text-sm font-medium">Correo</label>
                            <input v-model="form.correo" type="text" id="correo" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                        </div>

                        <div class="mb-5">
                            <label for="pagina" class="block mb-2 text-sm font-medium">Página Web</label>
                            <input v-model="form.pagina" type="text" id="pagina" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full p-2.5 dark:bg-gray-700 dark:border-gray-600 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                        </div>

                        <div class="mb-5">
                            <label for="telefono" class="block mb-2 text-sm font-medium text-gray-900 dark:text-white">Numero de telefono</label>
                            <div class="relative">
                                <div class="absolute inset-y-0 start-0 top-0 flex items-center ps-3.5 pointer-events-none">
                                    <svg class="w-4 h-4 text-gray-500 dark:text-gray-400" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="currentColor" viewBox="0 0 19 18">
                                        <path d="M18 13.446a3.02 3.02 0 0 0-.946-1.985l-1.4-1.4a3.054 3.054 0 0 0-4.218 0l-.7.7a.983.983 0 0 1-1.39 0l-2.1-2.1a.983.983 0 0 1 0-1.389l.7-.7a2.98 2.98 0 0 0 0-4.217l-1.4-1.4a2.824 2.824 0 0 0-4.218 0c-3.619 3.619-3 8.229 1.752 12.979C6.785 16.639 9.45 18 11.912 18a7.175 7.175 0 0 0 5.139-2.325A2.9 2.9 0 0 0 18 13.446Z"/>
                                    </svg>
                                </div>
                                <input v-model="form.telefono" type="text" id="telefono" class="bg-gray-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-blue-500 focus:border-blue-500 block w-full ps-10 p-2.5  dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400 dark:text-white dark:focus:ring-blue-500 dark:focus:border-blue-500">
                            </div>
                        </div>

                        <div class="mb-5">
                            <label for="imagen" class="block mb-3 text-sm font-medium">Imagen</label>
                            <div class="mx-auto flex flex-row gap-2 items-center mb-3">
                                <img class="size-[256px]" v-if="tenant.imagen" :src="'data:image/jpg;base64,' + tenant.imagen" width="256" height="256">
                                <img class="size-[256px]" v-if="previewImage" :src="previewImage" width="256" height="256">
                            </div>
                            <input class="block w-full text-sm text-gray-900 border border-gray-300 rounded-lg cursor-pointer bg-gray-50 dark:text-gray-400 focus:outline-none dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400" id="imagen" @input="form.imagen = $event.target.files[0]" type="file" accept="image/*">
                        </div>
                    </section>
                </div>
            </div>

            <button type="submit" class="text-white bg-blue-700 hover:bg-blue-800 focus:ring-4 focus:outline-none focus:ring-blue-300 font-medium rounded-lg text-sm w-full sm:w-auto px-5 py-2.5 text-center dark:bg-blue-600 dark:hover:bg-blue-700 dark:focus:ring-blue-800">Guardar</button>
        </form>
        -->
    </Layout>
</template>
