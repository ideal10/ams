import { createInertiaApp } from '@inertiajs/vue3';
import { createApp, h } from 'vue';
import type { DefineComponent } from 'vue';
import { can } from '@/admin/lib/can';
import { i18n } from '@/admin/lib/i18n';

// Admin panel, sign-in and profile: rendered in the browser only. Each page
// is its own chunk; admin.blade.php preloads the current one.
createInertiaApp({
    id: 'admin-app',
    title: (title) => (title ? `${title} · Admin · IDEAL.10` : 'Admin · IDEAL.10'),
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./admin/pages/**/*.vue');

        return pages[`./admin/pages/${name}.vue`]();
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(i18n)
            .use(can)
            .mount(el);
    },
    progress: { color: '#059669' },
});
