<script setup>
import Layout from '@/Layouts/PrivateMinimal.vue';
import { computed } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
//import { FwbSelect } from 'flowbite-vue';

const page = usePage();
const errors = computed(() => page.props.errors);

defineProps({ fiscalYears: Array, format: String });

const form = useForm({ vigencia: null, mes: null, file: null });
</script>

<template>
    <Layout :allow-create="false" @search="router.get(route('payroll_sheets.index'))" allow-save @save="form.post(route('payroll_sheets.store'))" allow-go-back>
        <h1 class="text-white text-md font-bold bg-bs-title-blue ps-2.5 py-0.5 mb-5">Upload Payroll Sheet</h1>

        <div v-if="errors?.parse" class="bg-bs-danger text-white p-2 rounded-lg m-4 mb-5">
            {{ errors.parse }}
        </div>

        <form>
            <div class="flex justify-between">
                <p class="text-sm mx-6 mb-6">All fields marked with (<span class="text-bs-danger font-bold">*</span>) are required</p>

                <p class="text-sm mx-6 mb-6">Format: {{ format }}</p>
            </div>

            <div class="flex flex-row gap-4 px-6 py-2">
                <div class="flex flex-col">
                    <label for="vigencia" class="mb-5 text-sm">Select the payroll sheet pension year: <span class="text-bs-danger font-bold">*</span></label>
                    <FwbSelect v-model="form.vigencia" :options="fiscalYears" placeholder="Select a year" required />
                </div>

                <div class="flex flex-col">
                    <label for="mes" class="mb-5 text-sm">Select the payroll sheet pension month: <span class="text-bs-danger font-bold">*</span></label>
                    <FwbSelect v-model="form.mes" :options="$meses" placeholder="Select a month" required />
                </div>

                <div class="flex flex-col flex-grow">
                    <label for="file" class="mb-5 text-sm">Payroll sheet Excel file (.xls, xlsx): <span class="text-bs-danger font-bold">*</span></label>
                    <input @input="form.file = $event.target.files[0]" type="file" id="file" class="block w-full text-sm text-gray-900 border border-gray-300 rounded-lg cursor-pointer bg-gray-50 dark:text-gray-400 focus:outline-none dark:bg-gray-700 dark:border-gray-600 dark:placeholder-gray-400" required>
                </div>
            </div>
        </form>
    </Layout>
</template>
