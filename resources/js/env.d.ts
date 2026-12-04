/// <reference types="vite/client" />

declare module '*.vue' {
    import type { DefineComponent } from 'vue';
    const component: DefineComponent<{}, {}, any>;
    export default component;
}

import type { Actions } from './shared/actions_plugin';
import type { Print } from './shared/format_plugin';
import type Echo from 'laravel-echo';
import type { default as PusherType } from 'pusher-js';

declare global {
    var $actions: Actions;
    var $print: Print;
    var Echo: Echo;
    var Pusher: typeof PusherType;
}

declare module '@vue/runtime-core' {
    interface ComponentCustomProperties {
        $actions: Actions;
        $print: Print;
    }
}
