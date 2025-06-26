<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const errors = computed(() => page.props.errors);

const props = defineProps({
    form: Object,
    tenant: {
        type: Object,
        required: false
    }
});

const previewImage = computed(() => {
    return props.form.imagen ? URL.createObjectURL(props.form.imagen) : null;
});

function setPasarelaPagoWompi() {
    props.form.pasarela_pago = 'wompi';
    props.form.ecollect_api_key = null;
    props.form.ecollect_entity_code = null;
    props.form.nuvei_api_key = null;
    props.form.nuvei_api_login = null;
}

function setPasarelaPagoEcollect() {
    props.form.pasarela_pago = 'ecollect';
    props.form.wompi_public_key = null;
    props.form.wompi_signing_key = null;
    props.form.wompi_public_key_local = null;
    props.form.wompi_signing_key_local = null;
    props.form.nuvei_api_key = null;
    props.form.nuvei_api_login = null;
}

function setPasarelaPagoNuvei() {
    props.form.pasarela_pago = 'nuvei';
    props.form.wompi_public_key = null;
    props.form.wompi_signing_key = null;
    props.form.wompi_public_key_local = null;
    props.form.wompi_signing_key_local = null;
    props.form.ecollect_api_key = null;
    props.form.ecollect_entity_code = null;
}
</script>

<template>
    <form @submit.prevent>
        <div class="mb-5">
            <h3 class="mb-4">Dominios</h3>

            <div class="mb-3 row">
                <label for="domain" class="col-sm-2 col-form-label">Dominio</label>
                <div class="col-sm-10">
                    <input v-model="form.domain" type="text" id="domain" class="form-control" required>
                </div>
            </div>
        </div>

        <div>
            <h3 class="mb-4">Financiero Database Credentials</h3>

            <div class="mb-3 row">
                <div class="col">
                    <label for="financiero_db_database" class="form-label">DB Name</label>
                    <input v-model="form.financiero_db.database" type="text" id="financiero_db_database" class="form-control" :class="{'is-invalid': errors?.financiero_db?.database}" required>
                    <p class="invalid-feedback">{{ errors?.financiero_db?.database }}</p>
                </div>

                <div class="col">
                    <label for="financiero_db_username" class="form-label">DB Username</label>
                    <input v-model="form.financiero_db.username" type="text" id="financiero_db_username" class="form-control" :class="{'is-invalid': errors?.financiero_db?.username}" required>
                    <p class="invalid-feedback">{{ errors?.financiero_db?.username }}</p>
                </div>

                <div class="col">
                    <label for="financiero_db_password" class="form-label">DB Password</label>
                    <input v-model="form.financiero_db.password" type="password" id="financiero_db_password" class="form-control" :class="{'is-invalid': errors?.financiero_db?.password}" required>
                    <p class="invalid-feedback">{{ errors?.financiero_db?.password }}</p>
                </div>
            </div>
        </div>

        <div>
            <h3 class="mb-4">Parámetros Financieros</h3>

            <div class="mb-3 row">
                <label for="cuentaBanco" class="col-sm-2 col-form-label">Cuenta Banco</label>
                <div class="col-sm-10">
                    <input v-model="form.cuentaBanco" type="text" id="cuentaBanco" class="form-control" :class="{'is-invalid': errors?.cuentaBanco}" required>
                    <p class="invalid-feedback">{{ errors?.cuentaBanco }}</p>
                </div>
            </div>

            <div class="mb-3 row">
                <label class="form-label">Pasarela de pago</label>
                <div>
                    <ul class="nav nav-tabs mb-3" id="pasarelaTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" type="button" @click="setPasarelaPagoWompi" :class="{ 'active': form.pasarela_pago == 'wompi' }">Wompi</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" type="button" @click="setPasarelaPagoEcollect" :class="{ 'active': form.pasarela_pago == 'ecollect' }">eCollect</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" type="button" @click="setPasarelaPagoNuvei" :class="{ 'active': form.pasarela_pago == 'nuvei' }">Nuvei</button>
                        </li>
                    </ul>

                    <div v-if="form.pasarela_pago == 'wompi'">
                        <div class="mb-3 row">
                            <div class="col">
                                <label for="wompi_public_key" class="form-label">Wompi Public Key</label>
                                <input v-model="form.wompi_public_key" type="text" id="wompi_public_key" class="form-control" :class="{'is-invalid': errors?.wompi_public_key}" required>
                                <p class="invalid-feedback">{{ errors?.wompi_public_key }}</p>
                            </div>

                            <div class="col">
                                <label for="wompi_public_key_local" class="form-label">Wompi Public Key Local</label>
                                <input v-model="form.wompi_public_key_local" type="text" id="wompi_public_key_local" class="form-control" :class="{'is-invalid': errors?.wompi_public_key_local}" required>
                                <p class="invalid-feedback">{{ errors?.wompi_public_key_local }}</p>
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <div class="col">
                                <label for="wompi_private_key" class="form-label">Wompi Private Key</label>
                                <input v-model="form.wompi_private_key" type="text" id="wompi_private_key" class="form-control" :class="{'is-invalid': errors?.wompi_private_key}" required>
                                <p class="invalid-feedback">{{ errors?.wompi_private_key }}</p>
                            </div>

                            <div class="col">
                                <label for="wompi_private_key_local" class="form-label">Wompi Private Key Local</label>
                                <input v-model="form.wompi_private_key_local" type="text" id="wompi_private_key_local" class="form-control" :class="{'is-invalid': errors?.wompi_private_key_local}" required>
                                <p class="invalid-feedback">{{ errors?.wompi_private_key_local }}</p>
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <div class="col">
                                <label for="wompi_events_secret" class="form-label">Wompi Events Secret</label>
                                <input v-model="form.wompi_events_secret" type="text" id="wompi_events_secret" class="form-control" :class="{'is-invalid': errors?.wompi_events_secret}" required>
                                <p class="invalid-feedback">{{ errors?.wompi_events_secret }}</p>
                            </div>

                            <div class="col">
                                <label for="wompi_events_secret_local" class="form-label">Wompi Events Secret Local</label>
                                <input v-model="form.wompi_events_secret_local" type="text" id="wompi_events_secret_local" class="form-control" :class="{'is-invalid': errors?.wompi_events_secret_local}" required>
                                <p class="invalid-feedback">{{ errors?.wompi_events_secret_local }}</p>
                            </div>
                        </div>

                        <div class="mb-3 row">
                            <div class="col">
                                <label for="wompi_integrity_secret" class="form-label">Wompi Integrity Secret</label>
                                <input v-model="form.wompi_integrity_secret" type="text" id="wompi_integrity_secret" class="form-control" :class="{'is-invalid': errors?.wompi_integrity_secret}" required>
                                <p class="invalid-feedback">{{ errors?.wompi_integrity_secret }}</p>
                            </div>

                            <div class="col">
                                <label for="wompi_integrity_secret_local" class="form-label">Wompi Integrity Secret Local</label>
                                <input v-model="form.wompi_integrity_secret_local" type="text" id="wompi_integrity_secret_local" class="form-control" :class="{'is-invalid': errors?.wompi_integrity_secret_local}" required>
                                <p class="invalid-feedback">{{ errors?.wompi_integrity_secret_local }}</p>
                            </div>
                        </div>
                    </div>
                    <div v-else-if="form.pasarela_pago == 'ecollect'">
                        <div class="mb-3">
                            <label for="ecollect_api_key" class="form-label">eCollect API Key</label>
                            <input v-model="form.ecollect_api_key" type="text" id="ecollect_api_key" class="form-control" :class="{'is-invalid': errors?.ecollect_api_key}" required>
                            <p class="invalid-feedback">{{ errors?.ecollect_api_key }}</p>
                        </div>
                        <div class="mb-3">
                            <label for="ecollect_entity_code" class="form-label">eCollect Entity Code</label>
                            <input v-model="form.ecollect_entity_code" type="text" id="ecollect_entity_code" class="form-control" :class="{'is-invalid': errors?.ecollect_entity_code}" required>
                            <p class="invalid-feedback">{{ errors?.ecollect_entity_code }}</p>
                        </div>
                        <div class="mb-3">
                            <label for="ecollect_service_code" class="form-label">eCollect Service Code</label>
                            <input v-model="form.ecollect_service_code" type="text" id="ecollect_service_code" class="form-control" :class="{'is-invalid': errors?.ecollect_service_code}" required>
                            <p class="invalid-feedback">{{ errors?.ecollect_service_code }}</p>
                        </div>
                    </div>
                    <div v-else-if="form.pasarela_pago == 'nuvei'">
                        <div class="mb-3">
                            <label for="nuvei_api_key" class="form-label">Nuvei API Key</label>
                            <input v-model="form.nuvei_api_key" type="text" id="nuvei_api_key" class="form-control" :class="{'is-invalid': errors?.nuvei_api_key}" required>
                            <p class="invalid-feedback">{{ errors?.nuvei_api_key }}</p>
                        </div>
                        <div class="mb-3">
                            <label for="nuvei_api_login" class="form-label">Nuvei API Login</label>
                            <input v-model="form.nuvei_api_login" type="text" id="nuvei_api_login" class="form-control" :class="{'is-invalid': errors?.nuvei_api_login}" required>
                            <p class="invalid-feedback">{{ errors?.nuvei_api_login }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div>
            <h3 class="mb-4">Datos Entidad</h3>

            <div class="mb-3 row">
                <div class="col">
                    <label for="nombre" class="form-label">Nombre</label>
                    <input v-model="form.nombre" type="text" id="nombre" class="form-control" :class="{'is-invalid': errors?.nombre}" required>
                    <p class="invalid-feedback">{{ errors?.nombre }}</p>
                </div>

                <div class="col">
                    <label for="departamento" class="form-label">Departamento</label>
                    <input v-model="form.departamento" type="text" id="departamento" class="form-control" :class="{'is-invalid': errors?.departamento}" required>
                    <p class="invalid-feedback">{{ errors?.departamento }}</p>
                </div>

                <div class="col">
                    <label for="entidad" class="form-label">Entidad</label>
                    <input v-model="form.entidad" type="text" id="entidad" class="form-control" :class="{'is-invalid': errors?.entidad}" required>
                    <p class="invalid-feedback">{{ errors?.entidad }}</p>
                </div>
            </div>

            <div class="mb-3 row">
                <div class="col">
                    <label for="lema" class="form-label">Lema</label>
                    <input v-model="form.lema" type="text" id="lema" class="form-control" :class="{'is-invalid': errors?.lema}" required>
                    <p class="invalid-feedback">{{ errors?.lema }}</p>
                </div>

                <div class="col">
                    <label for="nit" class="form-label">NIT</label>
                    <input v-model="form.nit" type="text" id="nit" class="form-control" :class="{'is-invalid': errors?.nit}" required>
                    <p class="invalid-feedback">{{ errors?.nit }}</p>
                </div>

                <div class="col">
                    <label for="direccion" class="form-label">Dirección</label>
                    <input v-model="form.direccion" type="text" id="direccion" class="form-control">
                </div>
            </div>

            <div class="mb-3 row">
                <div class="col">
                    <label for="correo" class="form-label">Correo</label>
                    <input v-model="form.correo" type="email" id="correo" class="form-control" :class="{'is-invalid': errors?.correo}">
                    <p class="invalid-feedback">{{ errors?.correo }}</p>
                </div>

                <div class="col">
                    <label for="pagina" class="form-label">Página Web</label>
                    <input v-model="form.pagina" type="text" id="pagina" class="form-control" :class="{'is-invalid': errors?.pagina}" required>
                    <p class="invalid-feedback">{{ errors?.pagina }}</p>
                </div>

                <div class="col">
                    <label for="telefono" class="form-label">Teléfono</label>
                    <input v-model="form.telefono" type="text" id="telefono" class="form-control" :class="{'is-invalid': errors?.telefono}">
                    <p class="invalid-feedback">{{ errors?.telefono }}</p>
                </div>
            </div>

            <div class="mb-3">
                <label for="imagen" class="form-label">Imagen / Escudo</label>

                <div class="mb-3 d-flex justify-content-around">
                    <div v-if="tenant?.imagen">
                        <img class="img-thumbnail d-block" :src="tenant.imagen" width="192" height="192">
                        <p class="px-1 form-text">Imagen Actual</p>
                    </div>

                    <div v-if="previewImage">
                        <img class="img-thumbnail d-block" :src="previewImage" width="192" height="192">
                        <p class="px-1 form-text">Nueva Imagen</p>
                    </div>
                </div>

                <input class="form-control" id="imagen" @input="form.imagen = $event.target.files[0]" type="file" accept="image/png">
            </div>
        </div>
    </form>
</template>
