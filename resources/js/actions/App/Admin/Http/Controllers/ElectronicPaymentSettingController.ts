import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../wayfinder'
/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::index
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:20
* @route '//localhost/admin/electronic-payment-settings'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '//localhost/admin/electronic-payment-settings',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::index
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:20
* @route '//localhost/admin/electronic-payment-settings'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::index
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:20
* @route '//localhost/admin/electronic-payment-settings'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::index
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:20
* @route '//localhost/admin/electronic-payment-settings'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::create
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:29
* @route '//localhost/admin/electronic-payment-settings/create'
*/
export const create = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '//localhost/admin/electronic-payment-settings/create',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::create
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:29
* @route '//localhost/admin/electronic-payment-settings/create'
*/
create.url = (options?: RouteQueryOptions) => {
    return create.definition.url + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::create
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:29
* @route '//localhost/admin/electronic-payment-settings/create'
*/
create.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::create
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:29
* @route '//localhost/admin/electronic-payment-settings/create'
*/
create.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(options),
    method: 'head',
})

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::store
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:36
* @route '//localhost/admin/electronic-payment-settings'
*/
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '//localhost/admin/electronic-payment-settings',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::store
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:36
* @route '//localhost/admin/electronic-payment-settings'
*/
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::store
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:36
* @route '//localhost/admin/electronic-payment-settings'
*/
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::edit
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:54
* @route '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}/edit'
*/
export const edit = (args: { electronic_payment_setting: number | { id: number } } | [electronic_payment_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

edit.definition = {
    methods: ["get","head"],
    url: '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}/edit',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::edit
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:54
* @route '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}/edit'
*/
edit.url = (args: { electronic_payment_setting: number | { id: number } } | [electronic_payment_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { electronic_payment_setting: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { electronic_payment_setting: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            electronic_payment_setting: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        electronic_payment_setting: typeof args.electronic_payment_setting === 'object'
        ? args.electronic_payment_setting.id
        : args.electronic_payment_setting,
    }

    return edit.definition.url
            .replace('{electronic_payment_setting}', parsedArgs.electronic_payment_setting.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::edit
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:54
* @route '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}/edit'
*/
edit.get = (args: { electronic_payment_setting: number | { id: number } } | [electronic_payment_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::edit
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:54
* @route '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}/edit'
*/
edit.head = (args: { electronic_payment_setting: number | { id: number } } | [electronic_payment_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: edit.url(args, options),
    method: 'head',
})

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::update
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:62
* @route '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}'
*/
export const update = (args: { electronic_payment_setting: number | { id: number } } | [electronic_payment_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put","patch"],
    url: '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}',
} satisfies RouteDefinition<["put","patch"]>

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::update
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:62
* @route '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}'
*/
update.url = (args: { electronic_payment_setting: number | { id: number } } | [electronic_payment_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { electronic_payment_setting: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { electronic_payment_setting: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            electronic_payment_setting: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        electronic_payment_setting: typeof args.electronic_payment_setting === 'object'
        ? args.electronic_payment_setting.id
        : args.electronic_payment_setting,
    }

    return update.definition.url
            .replace('{electronic_payment_setting}', parsedArgs.electronic_payment_setting.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::update
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:62
* @route '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}'
*/
update.put = (args: { electronic_payment_setting: number | { id: number } } | [electronic_payment_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::update
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:62
* @route '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}'
*/
update.patch = (args: { electronic_payment_setting: number | { id: number } } | [electronic_payment_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: update.url(args, options),
    method: 'patch',
})

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::destroy
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:78
* @route '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}'
*/
export const destroy = (args: { electronic_payment_setting: number | { id: number } } | [electronic_payment_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::destroy
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:78
* @route '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}'
*/
destroy.url = (args: { electronic_payment_setting: number | { id: number } } | [electronic_payment_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { electronic_payment_setting: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { electronic_payment_setting: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            electronic_payment_setting: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        electronic_payment_setting: typeof args.electronic_payment_setting === 'object'
        ? args.electronic_payment_setting.id
        : args.electronic_payment_setting,
    }

    return destroy.definition.url
            .replace('{electronic_payment_setting}', parsedArgs.electronic_payment_setting.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\ElectronicPaymentSettingController::destroy
* @see app/Admin/Http/Controllers/ElectronicPaymentSettingController.php:78
* @route '//localhost/admin/electronic-payment-settings/{electronic_payment_setting}'
*/
destroy.delete = (args: { electronic_payment_setting: number | { id: number } } | [electronic_payment_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

const ElectronicPaymentSettingController = { index, create, store, edit, update, destroy }

export default ElectronicPaymentSettingController