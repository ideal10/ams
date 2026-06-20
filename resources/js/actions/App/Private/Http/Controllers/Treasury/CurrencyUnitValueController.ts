import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::store
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:13
* @route '/private/treasury/currency_units/{currency_unit}/values'
*/
export const store = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/private/treasury/currency_units/{currency_unit}/values',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::store
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:13
* @route '/private/treasury/currency_units/{currency_unit}/values'
*/
store.url = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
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

    return store.definition.url
            .replace('{currency_unit}', parsedArgs.currency_unit.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::store
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:13
* @route '/private/treasury/currency_units/{currency_unit}/values'
*/
store.post = (args: { currency_unit: number | { id: number } } | [currency_unit: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::update
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:25
* @route '/private/treasury/currency_unit_values/{currency_unit_value}'
*/
export const update = (args: { currency_unit_value: number | { id: number } } | [currency_unit_value: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: update.url(args, options),
    method: 'patch',
})

update.definition = {
    methods: ["patch"],
    url: '/private/treasury/currency_unit_values/{currency_unit_value}',
} satisfies RouteDefinition<["patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::update
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:25
* @route '/private/treasury/currency_unit_values/{currency_unit_value}'
*/
update.url = (args: { currency_unit_value: number | { id: number } } | [currency_unit_value: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { currency_unit_value: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { currency_unit_value: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            currency_unit_value: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        currency_unit_value: typeof args.currency_unit_value === 'object'
        ? args.currency_unit_value.id
        : args.currency_unit_value,
    }

    return update.definition.url
            .replace('{currency_unit_value}', parsedArgs.currency_unit_value.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::update
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:25
* @route '/private/treasury/currency_unit_values/{currency_unit_value}'
*/
update.patch = (args: { currency_unit_value: number | { id: number } } | [currency_unit_value: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: update.url(args, options),
    method: 'patch',
})

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::activeToggle
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:37
* @route '/private/treasury/currency_unit_values/{currency_unit_value}/active_toggle'
*/
export const activeToggle = (args: { currency_unit_value: number | { id: number } } | [currency_unit_value: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

activeToggle.definition = {
    methods: ["patch"],
    url: '/private/treasury/currency_unit_values/{currency_unit_value}/active_toggle',
} satisfies RouteDefinition<["patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::activeToggle
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:37
* @route '/private/treasury/currency_unit_values/{currency_unit_value}/active_toggle'
*/
activeToggle.url = (args: { currency_unit_value: number | { id: number } } | [currency_unit_value: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { currency_unit_value: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { currency_unit_value: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            currency_unit_value: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        currency_unit_value: typeof args.currency_unit_value === 'object'
        ? args.currency_unit_value.id
        : args.currency_unit_value,
    }

    return activeToggle.definition.url
            .replace('{currency_unit_value}', parsedArgs.currency_unit_value.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::activeToggle
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:37
* @route '/private/treasury/currency_unit_values/{currency_unit_value}/active_toggle'
*/
activeToggle.patch = (args: { currency_unit_value: number | { id: number } } | [currency_unit_value: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::destroy
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:44
* @route '/private/treasury/currency_unit_values/{currency_unit_value}'
*/
export const destroy = (args: { currency_unit_value: number | { id: number } } | [currency_unit_value: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/private/treasury/currency_unit_values/{currency_unit_value}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::destroy
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:44
* @route '/private/treasury/currency_unit_values/{currency_unit_value}'
*/
destroy.url = (args: { currency_unit_value: number | { id: number } } | [currency_unit_value: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { currency_unit_value: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { currency_unit_value: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            currency_unit_value: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        currency_unit_value: typeof args.currency_unit_value === 'object'
        ? args.currency_unit_value.id
        : args.currency_unit_value,
    }

    return destroy.definition.url
            .replace('{currency_unit_value}', parsedArgs.currency_unit_value.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\CurrencyUnitValueController::destroy
* @see app/Private/Http/Controllers/Treasury/CurrencyUnitValueController.php:44
* @route '/private/treasury/currency_unit_values/{currency_unit_value}'
*/
destroy.delete = (args: { currency_unit_value: number | { id: number } } | [currency_unit_value: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

const CurrencyUnitValueController = { store, update, activeToggle, destroy }

export default CurrencyUnitValueController