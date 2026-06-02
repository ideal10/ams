<script setup>
import Layout from '@/Layouts/PrivateMinimal.vue';
import { router } from '@inertiajs/vue3';

const { payrollSheet } = defineProps({ payrollSheet: Object });
</script>

<template>
    <Layout
        @search="router.get(route('payroll_sheets.index'))"
        allow-create
        @create="router.get(route('payroll_sheets.create'))"
    >
        <h1 class="text-white text-md font-bold bg-bs-title-blue ps-2.5 py-0.5">
            Payroll Sheet Detail
        </h1>

        <table class="text-xs table-auto w-full m-2">
            <thead>
                <tr>
                    <th class="bg-bs-secondary text-center py-1">Code</th>
                    <th class="bg-bs-secondary text-start px-2">File Name</th>
                    <th class="bg-bs-secondary text-start px-2">Uploaded At</th>
                    <th class="bg-bs-secondary text-start px-2">Responsible User</th>
                    <th class="bg-bs-secondary text-start px-2">Format</th>
                </tr>
            </thead>
            <tbody>
                <tr class="bg-gray-100 hover:text-white hover:bg-bs-primary">
                    <td class="border-e-4 border-white text-center py-4">{{ payrollSheet.id }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ payrollSheet.filename }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ $date(payrollSheet.created_at) }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ payrollSheet.user?.name ?? 'No user' }}</td>
                    <td class="border-e-4 border-white py-4 px-2">{{ payrollSheet.operador ?? 'No format' }}</td>
                </tr>
            </tbody>
        </table>
    </Layout>
</template>
