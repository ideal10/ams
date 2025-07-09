/// <reference types="vite/client" />

declare module '*.vue' {
    import type { DefineComponent } from 'vue';
    const component: DefineComponent<{}, {}, any>;
    export default component;
}

import { route as routeFn } from 'ziggy-js';
import type { Actions } from './shared/actions_plugin';
import type { Print } from './shared/format_plugin';

declare global {
    var route: typeof routeFn;
    var $actions: Actions;
    var $print: Print;
}

declare module '@vue/runtime-core' {
    interface ComponentCustomProperties {
        route: typeof routeFn;
        $actions: Actions;
        $print: Print;
    }
}
