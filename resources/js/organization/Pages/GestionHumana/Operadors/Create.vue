<script setup>
import Layout from '@/Layouts/PrivateMinimal.vue';
import { router, useForm } from '@inertiajs/vue3';

const form = useForm({ nombre: '' });
</script>

<template>
    <Layout :allow-create="false" @search="router.get(route('operadors.index'))" allow-save @save="form.post(route('operadors.store'))" allow-go-back>
        <h1 class="text-white text-md font-bold bg-bs-title-blue ps-2.5 py-0.5">Agregar Operador</h1>

        <form>
            <label for="nombre" class="form-label">Nombre del operador</label>
            <input v-model="form.nombre" type="text" id="nombre" class="form-input" required>
        </form>
    </Layout>
</template>
