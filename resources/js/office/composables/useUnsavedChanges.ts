import { computed, onBeforeUnmount, onMounted, ref, type Ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useMessages } from '@/office/composables/useMessages';

/**
 * Whether a form changed since it was loaded or saved, and the question
 * before leaving it: the browser's own when the tab closes, ours when the
 * screen goes to another page.
 */
export function useUnsavedChanges(values: () => unknown, active: Ref<boolean> | (() => boolean) = () => true) {
    const messages = useMessages();
    const saved = ref(JSON.stringify(values()));
    const isActive = () => (typeof active === 'function' ? active() : active.value);
    const hasChanges = computed(() => isActive() && JSON.stringify(values()) !== saved.value);
    let allowed = false;

    const onUnload = (event: BeforeUnloadEvent) => {
        if (!allowed && hasChanges.value) {
            event.preventDefault();
        }
    };

    let removeListener: (() => void) | undefined;

    onMounted(() => {
        window.addEventListener('beforeunload', onUnload);
        removeListener = router.on('before', (event) => {
            const visit = event.detail.visit;
            if (allowed || !hasChanges.value || visit.method !== 'get' || visit.prefetch) {
                return;
            }
            event.preventDefault();
            messages.confirm('Hay cambios sin guardar', 'Si continúa, se perderán los cambios.').then((leave) => {
                if (leave) {
                    allowed = true;
                    router.visit(visit.url);
                }
            });
        });
    });

    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', onUnload);
        removeListener?.();
    });

    return {
        hasChanges,
        /** What is on the screen is what is saved. */
        markSaved() {
            saved.value = JSON.stringify(values());
        },
        /** Lets the page go without asking, after a save that moves on. */
        allowLeaving() {
            allowed = true;
        },
    };
}
