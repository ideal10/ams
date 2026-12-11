<script setup lang="ts">
// Sign-in and password recovery: a rounded white card with the logo on top.
</script>

<template>
    <div class="min-h-screen flex items-center justify-center px-4 py-10 bg-gray-100 text-gray-900">
        <div class="w-full sm:max-w-md px-6 py-8 sm:px-8 bg-white shadow-md rounded-3xl">
            <!-- A full page load: the home page is in the Site's bundle. -->
            <a href="/" class="flex justify-center mb-6">
                <img src="/assets/img/logo/ideal10.svg" alt="IDEAL.10" class="h-24 w-auto">
            </a>

            <slot />
        </div>
    </div>
</template>
