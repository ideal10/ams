import { onMounted, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';

type EchoChannel = ReturnType<typeof window.Echo.channel>;

/**
 * Subscribe to a Pusher channel and reload the page when the given event fires.
 *
 * Usage:
 *   useResourceChannel('App.Models.Property.1', '.ElectronicPaymentStatusUpdated');
 *   useResourceChannel('tenant', '.SomeEvent', () => customHandler());
 */
export function useResourceChannel(
    channel: string,
    event: string,
    onEvent?: (payload: unknown) => void,
): void {
    let subscription: EchoChannel | null = null;

    onMounted(() => {
        if (!window.Echo) {
            return;
        }

        subscription = window.Echo.channel(channel);
        subscription.listen(event, (payload: unknown) => {
            if (onEvent) {
                onEvent(payload);
            } else {
                router.reload();
            }
        });
    });

    onUnmounted(() => {
        if (subscription) {
            window.Echo.leaveChannel(channel);
        }
    });
}
