<script setup lang="ts">
import { computed } from 'vue';

const { type, dismissable } = defineProps<{ message: string, type: string, dismissable?: boolean }>();

const alertClass = computed(() => {
    let alertClass = 'alert my-2 ';

    switch (type) {
        case 'success':
            alertClass += 'alert-success ';
            break;
        case 'warning':
            alertClass += 'alert-warning ';
            break;
        case 'danger':
            alertClass += 'alert-danger ';
            break;
        default:
        case 'info':
            alertClass += 'alert-info ';
            break;
    }

    if (dismissable) {
        alertClass += 'alert-dismissible ';
    }

    return alertClass + 'fade show';
});
</script>

<template>
    <div role="alert" :class="alertClass">
        {{ message }}

        <button v-if="dismissable" type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
</template>
