import { createApp, h } from 'vue'
import { createInertiaApp, router } from '@inertiajs/vue3'
import { ZiggyVue } from '~ziggy-vue'
import VueEcho from 'vue-echo-laravel'
import { initFlowbite } from 'flowbite'
import numbers from './numbers'
import LoadScript from 'vue-plugin-load-script'
import Vue3Signature from "vue3-signature"
import { MAX as uuidMAX, NIL as uuidNIL, parse as uuidParse, stringify as uuidStringify, v1 as uuidV1, v1ToV6 as uuidV1ToV6, v3 as uuidV3, v4 as uuidV4, v5 as uuidV5, v6 as uuidV6, v6ToV1 as uuidV6ToV1, v7 as uuidV7, validate as uuidValidate, version as uuidVersion } from 'uuid'
const uuid = { MAX: uuidMAX, NIL: uuidNIL, parse: uuidParse, stringify: uuidStringify, v1: uuidV1, v1ToV6: uuidV1ToV6, v3: uuidV3, v4: uuidV4, v5: uuidV5, v6: uuidV6, v6ToV1: uuidV6ToV1, v7: uuidV7, validate: uuidValidate, version: uuidVersion }

router.on('navigate', () => {
    initFlowbite()
})

createInertiaApp({
    progress: {
        includeCSS: true
    },
    resolve: name => {
        const pages = import.meta.glob('./Pages/**/*.vue', { eager: true })
        return pages[`./Pages/${name}.vue`]
    },
    setup({ el, App, props, plugin }) {
        let app = createApp({ render: () => h(App, props) })

        app.config.globalProperties.$numbers = numbers
        app.config.globalProperties.$month = month => new Date(new Date().getFullYear(), month - 1, 1).toLocaleString('es-CO', { month: 'long' })
        app.config.globalProperties.$date = date => new Date(date).toLocaleString('es-CO', { month: 'long', day: 'numeric', year: 'numeric' })
        app.config.globalProperties.$goBack = () => window.history.back()
        app.config.globalProperties.$goForward = () => window.history.forward()
        app.config.globalProperties.$uuid = uuid

        app.use(plugin)
            .use(ZiggyVue)
            .use(LoadScript)
            .use(Vue3Signature)
            /*.use(VueEcho, {
                broadcaster: 'pusher',
                key: import.meta.env.VITE_PUSHER_APP_KEY,
                wsHost: import.meta.env.VITE_PUSHER_HOST,
                wsPort: import.meta.VITE_PUSHER_PORT,
                wssPort: import.meta.VITE_PUSHER_PORT,
                forceTLS: false,
                encrypted: true,
                disableStats: true,
                enabledTransports: ['ws', 'wss']
            })
            */
            .mount(el)
    },
})
