import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';

// main's AMS welcome page, served at `/` on the admin domains while the Site
// is dark (APP_SITE_DOMAINS, see App\Http\Controllers\WelcomeController). It
// keeps its Bootstrap look, so it has its own bundle apart from the Tailwind Admin.
createInertiaApp({
    id: 'welcome-app',
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./welcome/pages/**/*.vue', { eager: true });

        return pages[`./welcome/pages/${name}.vue`];
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: { showSpinner: true },
});
