<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const { type, dismissable } = defineProps<{
    message: string,
    type: string,
    dismissable?: boolean,
    /** Link to the page that resolves the message, shown after it. */
    action?: { label: string, href: string },
}>();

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
        <Link v-if="action" :href="action.href" class="alert-link ms-1">{{ action.label }} <i class="bi bi-arrow-right" aria-hidden="true"></i></Link>

        <button v-if="dismissable" type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
</template>
