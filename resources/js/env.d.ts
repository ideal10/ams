/// <reference types="vite/client" />

declare module '*.vue' {
    import type { DefineComponent } from 'vue';
    const component: DefineComponent<{}, {}, any>;
    export default component;
}

import { route as routeFn } from 'ziggy-js';
import type { Actions } from './shared/actions_plugin';
import type { Print } from './shared/format_plugin';
import type Echo from 'laravel-echo';
import type { default as PusherType } from 'pusher-js';

declare global {
    var route: typeof routeFn;
    var $actions: Actions;
    var $print: Print;
    var Echo: Echo;
    var Pusher: typeof PusherType;
    var BroadcastConfig: {
        key: string | null;
        cluster: string | null;
        host: string | null;
        port: number;
        scheme: string;
    };
    var AppConfig: {
        name: string | null;
    };
}

declare module '@vue/runtime-core' {
    interface ComponentCustomProperties {
        route: typeof routeFn;
        $actions: Actions;
        $print: Print;
    }
}
