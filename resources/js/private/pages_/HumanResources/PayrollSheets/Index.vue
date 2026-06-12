<script setup>
import Layout from '@/Layouts/PrivateMinimal.vue';
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

const page = usePage();
const success = computed(() => page.props.flash.success);

defineProps({ payrollSheets: Array });
</script>

<template>
    <Layout allow-create @create="router.get(route('payroll_sheets.create'))" @search="router.reload()" allow-go-back>
        <h1 class="text-white text-md font-bold bg-bs-title-blue ps-2.5 py-0.5 mb-5">Search Payroll Sheets</h1>

        <div v-if="success" class="bg-bs-success text-white p-2 rounded-lg m-4 mb-5">
            {{ success }}
        </div>

        <table class="text-xs table-auto w-full">
            <thead>
                <tr>
                    <th class="bg-bs-secondary text-center py-1">Code</th>
                    <th class="bg-bs-secondary text-start px-2">File Name</th>
                    <th class="bg-bs-secondary text-start px-2">Uploaded At</th>
                    <th class="bg-bs-secondary text-start px-2">Responsible User</th>
                    <th class="bg-bs-secondary text-start px-2">Format</th>
                    <th class="bg-bs-secondary text-start px-2">Status</th>
                    <th class="bg-bs-secondary text-start px-2">Actions</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="payrollSheet in payrollSheets" @dblclick="router.get(route('payroll_sheets.show', payrollSheet.id))" class="bg-gray-100 hover:text-white hover:bg-bs-primary">
                    <td class="border-e-4 border-white text-center py-4">{{ payrollSheet.id }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ payrollSheet.filename }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ $date(payrollSheet.created_at) }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ payrollSheet.user?.name ?? 'No user' }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ payrollSheet.operador }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ payrollSheet.aprobada ? 'Approved' : (payrollSheet.is_trashed ? 'Voided' : 'Active') }}</td>
                    <td class="border-e-4 border-white py-4 px-2">
                        <!-- <button @click="" class="bg-bs-primary text-white p-1 rounded-lg">Ver</button> -->
                        <button v-if="!(payrollSheet.aprobada || payrollSheet.is_trashed)" @click="router.delete(route('payroll_sheets.destroy', payrollSheet.id))" class="bg-bs-primary text-white p-1 rounded-lg">Void</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </Layout>
</template>
