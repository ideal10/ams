import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::index
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:18
* @route '/private/treasury/currency_units'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/private/treasury/currency_units',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::index
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:18
* @route '/private/treasury/currency_units'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::index
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:18
* @route '/private/treasury/currency_units'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::index
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:18
* @route '/private/treasury/currency_units'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::store
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:41
* @route '/private/treasury/currency_units'
*/
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/private/treasury/currency_units',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::store
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:41
* @route '/private/treasury/currency_units'
*/
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::store
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:41
* @route '/private/treasury/currency_units'
*/
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::show
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:29
* @route '/private/treasury/currency_units/{currency_unit}'
*/
export const show = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

show.definition = {
    methods: ["get","head"],
    url: '/private/treasury/currency_units/{currency_unit}',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::show
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:29
* @route '/private/treasury/currency_units/{currency_unit}'
*/
show.url = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { currency_unit: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { currency_unit: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            currency_unit: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        currency_unit: typeof args.currency_unit === 'object'
        ? args.currency_unit.id
        : args.currency_unit,
    }

    return show.definition.url
            .replace('{currency_unit}', parsedArgs.currency_unit.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::show
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:29
* @route '/private/treasury/currency_units/{currency_unit}'
*/
show.get = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::show
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:29
* @route '/private/treasury/currency_units/{currency_unit}'
*/
show.head = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: show.url(args, options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::update
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:55
* @route '/private/treasury/currency_units/{currency_unit}'
*/
export const update = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put","patch"],
    url: '/private/treasury/currency_units/{currency_unit}',
} satisfies RouteDefinition<["put","patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::update
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:55
* @route '/private/treasury/currency_units/{currency_unit}'
*/
update.url = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { currency_unit: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { currency_unit: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            currency_unit: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        currency_unit: typeof args.currency_unit === 'object'
        ? args.currency_unit.id
        : args.currency_unit,
    }

    return update.definition.url
            .replace('{currency_unit}', parsedArgs.currency_unit.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::update
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:55
* @route '/private/treasury/currency_units/{currency_unit}'
*/
update.put = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::update
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:55
* @route '/private/treasury/currency_units/{currency_unit}'
*/
update.patch = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: update.url(args, options),
    method: 'patch',
})

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::destroy
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:71
* @route '/private/treasury/currency_units/{currency_unit}'
*/
export const destroy = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/private/treasury/currency_units/{currency_unit}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::destroy
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:71
* @route '/private/treasury/currency_units/{currency_unit}'
*/
destroy.url = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { currency_unit: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { currency_unit: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            currency_unit: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        currency_unit: typeof args.currency_unit === 'object'
        ? args.currency_unit.id
        : args.currency_unit,
    }

    return destroy.definition.url
            .replace('{currency_unit}', parsedArgs.currency_unit.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::destroy
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:71
* @route '/private/treasury/currency_units/{currency_unit}'
*/
destroy.delete = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::activeToggle
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:64
* @route '/private/treasury/currency_units/{currency_unit}/active_toggle'
*/
export const activeToggle = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

activeToggle.definition = {
    methods: ["patch"],
    url: '/private/treasury/currency_units/{currency_unit}/active_toggle',
} satisfies RouteDefinition<["patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::activeToggle
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:64
* @route '/private/treasury/currency_units/{currency_unit}/active_toggle'
*/
activeToggle.url = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { currency_unit: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { currency_unit: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            currency_unit: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        currency_unit: typeof args.currency_unit === 'object'
        ? args.currency_unit.id
        : args.currency_unit,
    }

    return activeToggle.definition.url
            .replace('{currency_unit}', parsedArgs.currency_unit.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitController::activeToggle
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitController.php:64
* @route '/private/treasury/currency_units/{currency_unit}/active_toggle'
*/
activeToggle.patch = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

const CurrencyUnitController = { index, store, show, update, destroy, activeToggle }

export default CurrencyUnitController