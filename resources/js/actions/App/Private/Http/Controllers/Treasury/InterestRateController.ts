import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::index
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:18
* @route '/private/treasury/interest_rates'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/private/treasury/interest_rates',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::index
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:18
* @route '/private/treasury/interest_rates'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::index
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:18
* @route '/private/treasury/interest_rates'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::index
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:18
* @route '/private/treasury/interest_rates'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::create
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:37
* @route '/private/treasury/interest_rates/create'
*/
export const create = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '/private/treasury/interest_rates/create',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::create
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:37
* @route '/private/treasury/interest_rates/create'
*/
create.url = (options?: RouteQueryOptions) => {
    return create.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::create
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:37
* @route '/private/treasury/interest_rates/create'
*/
create.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::create
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:37
* @route '/private/treasury/interest_rates/create'
*/
create.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::store
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:42
* @route '/private/treasury/interest_rates'
*/
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/private/treasury/interest_rates',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::store
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:42
* @route '/private/treasury/interest_rates'
*/
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::store
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:42
* @route '/private/treasury/interest_rates'
*/
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::edit
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:56
* @route '/private/treasury/interest_rates/{interest_rate}/edit'
*/
export const edit = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

edit.definition = {
    methods: ["get","head"],
    url: '/private/treasury/interest_rates/{interest_rate}/edit',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::edit
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:56
* @route '/private/treasury/interest_rates/{interest_rate}/edit'
*/
edit.url = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { interest_rate: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { interest_rate: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            interest_rate: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        interest_rate: typeof args.interest_rate === 'object'
        ? args.interest_rate.id
        : args.interest_rate,
    }

    return edit.definition.url
            .replace('{interest_rate}', parsedArgs.interest_rate.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::edit
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:56
* @route '/private/treasury/interest_rates/{interest_rate}/edit'
*/
edit.get = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::edit
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:56
* @route '/private/treasury/interest_rates/{interest_rate}/edit'
*/
edit.head = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: edit.url(args, options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::update
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:61
* @route '/private/treasury/interest_rates/{interest_rate}'
*/
export const update = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put","patch"],
    url: '/private/treasury/interest_rates/{interest_rate}',
} satisfies RouteDefinition<["put","patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::update
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:61
* @route '/private/treasury/interest_rates/{interest_rate}'
*/
update.url = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { interest_rate: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { interest_rate: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            interest_rate: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        interest_rate: typeof args.interest_rate === 'object'
        ? args.interest_rate.id
        : args.interest_rate,
    }

    return update.definition.url
            .replace('{interest_rate}', parsedArgs.interest_rate.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::update
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:61
* @route '/private/treasury/interest_rates/{interest_rate}'
*/
update.put = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::update
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:61
* @route '/private/treasury/interest_rates/{interest_rate}'
*/
update.patch = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: update.url(args, options),
    method: 'patch',
})

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::destroy
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:82
* @route '/private/treasury/interest_rates/{interest_rate}'
*/
export const destroy = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/private/treasury/interest_rates/{interest_rate}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::destroy
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:82
* @route '/private/treasury/interest_rates/{interest_rate}'
*/
destroy.url = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { interest_rate: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { interest_rate: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            interest_rate: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        interest_rate: typeof args.interest_rate === 'object'
        ? args.interest_rate.id
        : args.interest_rate,
    }

    return destroy.definition.url
            .replace('{interest_rate}', parsedArgs.interest_rate.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::destroy
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:82
* @route '/private/treasury/interest_rates/{interest_rate}'
*/
destroy.delete = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::activeToggle
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:75
* @route '/private/treasury/interest_rates/{interest_rate}/active_toggle'
*/
export const activeToggle = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

activeToggle.definition = {
    methods: ["patch"],
    url: '/private/treasury/interest_rates/{interest_rate}/active_toggle',
} satisfies RouteDefinition<["patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::activeToggle
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:75
* @route '/private/treasury/interest_rates/{interest_rate}/active_toggle'
*/
activeToggle.url = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { interest_rate: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { interest_rate: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            interest_rate: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        interest_rate: typeof args.interest_rate === 'object'
        ? args.interest_rate.id
        : args.interest_rate,
    }

    return activeToggle.definition.url
            .replace('{interest_rate}', parsedArgs.interest_rate.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\InterestRateController::activeToggle
* @see app/Private/Http/Controllers/Treasury/InterestRateController.php:75
* @route '/private/treasury/interest_rates/{interest_rate}/active_toggle'
*/
activeToggle.patch = (args: { interest_rate: number | { id: number } } | [interest_rate: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

const InterestRateController = { index, create, store, edit, update, destroy, activeToggle }

export default InterestRateController