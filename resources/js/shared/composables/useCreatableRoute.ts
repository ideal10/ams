import { usePage } from '@inertiajs/vue3';

/**
 * Whether the page may show the "Nuevo" link of a create route. Hidden when
 * the server shared the creatable routes and this one is not among them
 * (Office permissions); portals that share none (Admin) always show it.
 */
export function useCreatableRoute(): (routeName: string) => boolean {
    const page = usePage<{ auth?: { creatableRoutes?: string[] } }>();

    return (routeName) => {
        const creatable = page.props.auth?.creatableRoutes;

        return creatable === undefined || creatable.includes(routeName);
    };
}
