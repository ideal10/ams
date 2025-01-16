<script setup>
import Layout from '~Layouts/PrivateMinimal.vue';
import { computed } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { FwbSelect } from 'flowbite-vue';

const page = usePage();
const errors = computed(() => page.props.errors);

const form = useForm({ vigencia: null, mes: null, file: null });
</script>

<template>
    <Layout :allow-create="false" @search="router.get(route('raw_planillas.index'))" allow-save @save="form.post(route('raw_planillas.store'))" allow-go-back>
        <h1 class="text-white text-md font-bold bg-bs-title-blue ps-2.5 py-0.5">Cargue Planilla</h1>

        <div v-if="errors?.parse" class="bg-bs-danger text-white p-2 rounded-lg">
            {{ errors.parse }}
        </div>

        <form>
            <div class="flex flex-col gap-1">
                <label for="vigencia" class="form-label">Año de la planilla</label>
                <input v-model="form.vigencia" type="number" id="vigencia" class="form-input" required>
            </div>

            <div>
                <label for="mes" class="form-label">Mes de la planilla</label>
                <FwbSelect class="mb-5" v-model="form.mes" :options="$meses" label="Mes" placeholder="Seleccione un mes" required />
            </div>

            <label for="file" class="form-label">Archivo excel de la planilla</label>
            <input @input="form.file = $event.target.files[0]" type="file" id="file" class="form-input" required>
        </form>
    </Layout>
</template>
