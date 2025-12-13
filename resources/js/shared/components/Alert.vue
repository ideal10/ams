<script setup lang="ts">
import { computed } from 'vue';

const { type, dismissable } = defineProps<{ message: string, type: string, dismissable?: boolean }>();

const alertClass = computed(() => {
    let alertClass = 'alert fade show ';

    switch (type) {
        case 'success':
            alertClass += 'alert-success';
        case 'warning':
            alertClass += 'alert-warning';
        case 'danger':
            alertClass += 'alert-danger';
        default:
        case 'info':
            alertClass += 'alert-info';
    }

    if (dismissable) {
        alertClass += ' alert-dismissible';
    }

    return alertClass;
});
</script>

<template>
    <div role="alert" :class="alertClass">
        {{ message }}

        <button v-if="dismissable" type="button" class="close" data-dismiss="alert" aria-label="Cerrar">
            <span aria-hidden="true">&times;</span>
        </button>
    </div>
</template>
