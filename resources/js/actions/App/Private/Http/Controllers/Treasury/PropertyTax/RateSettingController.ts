import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:20
* @route '/private/treasury/property_tax/settings/rate_settings'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/rate_settings',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:20
* @route '/private/treasury/property_tax/settings/rate_settings'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:20
* @route '/private/treasury/property_tax/settings/rate_settings'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:20
* @route '/private/treasury/property_tax/settings/rate_settings'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:42
* @route '/private/treasury/property_tax/settings/rate_settings/create'
*/
export const create = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/rate_settings/create',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:42
* @route '/private/treasury/property_tax/settings/rate_settings/create'
*/
create.url = (options?: RouteQueryOptions) => {
    return create.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:42
* @route '/private/treasury/property_tax/settings/rate_settings/create'
*/
create.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:42
* @route '/private/treasury/property_tax/settings/rate_settings/create'
*/
create.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:50
* @route '/private/treasury/property_tax/settings/rate_settings'
*/
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/private/treasury/property_tax/settings/rate_settings',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:50
* @route '/private/treasury/property_tax/settings/rate_settings'
*/
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:50
* @route '/private/treasury/property_tax/settings/rate_settings'
*/
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:74
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}/edit'
*/
export const edit = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

edit.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/rate_settings/{rate_setting}/edit',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:74
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}/edit'
*/
edit.url = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { rate_setting: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { rate_setting: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            rate_setting: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        rate_setting: typeof args.rate_setting === 'object'
        ? args.rate_setting.id
        : args.rate_setting,
    }

    return edit.definition.url
            .replace('{rate_setting}', parsedArgs.rate_setting.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:74
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}/edit'
*/
edit.get = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:74
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}/edit'
*/
edit.head = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: edit.url(args, options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:83
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}'
*/
export const update = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put","patch"],
    url: '/private/treasury/property_tax/settings/rate_settings/{rate_setting}',
} satisfies RouteDefinition<["put","patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:83
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}'
*/
update.url = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { rate_setting: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { rate_setting: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            rate_setting: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        rate_setting: typeof args.rate_setting === 'object'
        ? args.rate_setting.id
        : args.rate_setting,
    }

    return update.definition.url
            .replace('{rate_setting}', parsedArgs.rate_setting.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:83
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}'
*/
update.put = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:83
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}'
*/
update.patch = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: update.url(args, options),
    method: 'patch',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:114
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}'
*/
export const destroy = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/private/treasury/property_tax/settings/rate_settings/{rate_setting}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:114
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}'
*/
destroy.url = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { rate_setting: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { rate_setting: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            rate_setting: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        rate_setting: typeof args.rate_setting === 'object'
        ? args.rate_setting.id
        : args.rate_setting,
    }

    return destroy.definition.url
            .replace('{rate_setting}', parsedArgs.rate_setting.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:114
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}'
*/
destroy.delete = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:107
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}/active_toggle'
*/
export const activeToggle = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

activeToggle.definition = {
    methods: ["patch"],
    url: '/private/treasury/property_tax/settings/rate_settings/{rate_setting}/active_toggle',
} satisfies RouteDefinition<["patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:107
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}/active_toggle'
*/
activeToggle.url = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { rate_setting: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { rate_setting: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            rate_setting: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        rate_setting: typeof args.rate_setting === 'object'
        ? args.rate_setting.id
        : args.rate_setting,
    }

    return activeToggle.definition.url
            .replace('{rate_setting}', parsedArgs.rate_setting.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\RateSettingController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController.php:107
* @route '/private/treasury/property_tax/settings/rate_settings/{rate_setting}/active_toggle'
*/
activeToggle.patch = (args: { rate_setting: number | { id: number } } | [rate_setting: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

const RateSettingController = { index, create, store, edit, update, destroy, activeToggle }

export default RateSettingController