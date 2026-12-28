<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const props = defineProps<{
    message: string,
    type: string,
    dismissable?: boolean,
    /** Link to the page that resolves the message, shown after it. */
    action?: { label: string, href: string },
}>();

/**
 * Dismissal is Vue's, not Bootstrap's `data-bs-dismiss`: that removes the node
 * behind Vue's back, and the next re-render (a new flash message after a visit
 * that returns to the same page) fails with "insertBefore / nextSibling of null".
 */
const isDismissed = ref(false);

const page = usePage();

/** A new message, or the same one again after another visit, shows again. */
watch(() => [props.message, page.props], () => {
    isDismissed.value = false;
});

const alertClass = computed(() => {
    let alertClass = 'alert my-2 ';

    switch (props.type) {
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

    if (props.dismissable) {
        alertClass += 'alert-dismissible ';
    }

    return alertClass + 'fade show';
});
</script>

<template>
    <div v-if="!isDismissed" role="alert" :class="alertClass">
        {{ message }}
        <Link v-if="action" :href="action.href" class="alert-link ms-1">{{ action.label }} <i class="bi bi-arrow-right" aria-hidden="true"></i></Link>

        <button v-if="dismissable" type="button" class="btn-close" aria-label="Cerrar" @click="isDismissed = true"></button>
    </div>
</template>
