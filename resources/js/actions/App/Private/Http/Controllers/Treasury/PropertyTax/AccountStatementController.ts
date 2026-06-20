import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:24
* @route '/private/treasury/account_statements'
*/
const indexf4f80d26af6ebca54287bf4b43953b44 = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: indexf4f80d26af6ebca54287bf4b43953b44.url(options),
    method: 'get',
})

indexf4f80d26af6ebca54287bf4b43953b44.definition = {
    methods: ["get","head"],
    url: '/private/treasury/account_statements',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:24
* @route '/private/treasury/account_statements'
*/
indexf4f80d26af6ebca54287bf4b43953b44.url = (options?: RouteQueryOptions) => {
    return indexf4f80d26af6ebca54287bf4b43953b44.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:24
* @route '/private/treasury/account_statements'
*/
indexf4f80d26af6ebca54287bf4b43953b44.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: indexf4f80d26af6ebca54287bf4b43953b44.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:24
* @route '/private/treasury/account_statements'
*/
indexf4f80d26af6ebca54287bf4b43953b44.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: indexf4f80d26af6ebca54287bf4b43953b44.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:24
* @route '/private/treasury/properties/{property}/account_statements'
*/
const indexf2a6352cbb10992f21b4eb6c463a68ba = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: indexf2a6352cbb10992f21b4eb6c463a68ba.url(args, options),
    method: 'get',
})

indexf2a6352cbb10992f21b4eb6c463a68ba.definition = {
    methods: ["get","head"],
    url: '/private/treasury/properties/{property}/account_statements',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:24
* @route '/private/treasury/properties/{property}/account_statements'
*/
indexf2a6352cbb10992f21b4eb6c463a68ba.url = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { property: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { property: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            property: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        property: typeof args.property === 'object'
        ? args.property.id
        : args.property,
    }

    return indexf2a6352cbb10992f21b4eb6c463a68ba.definition.url
            .replace('{property}', parsedArgs.property.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:24
* @route '/private/treasury/properties/{property}/account_statements'
*/
indexf2a6352cbb10992f21b4eb6c463a68ba.get = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: indexf2a6352cbb10992f21b4eb6c463a68ba.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:24
* @route '/private/treasury/properties/{property}/account_statements'
*/
indexf2a6352cbb10992f21b4eb6c463a68ba.head = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: indexf2a6352cbb10992f21b4eb6c463a68ba.url(args, options),
    method: 'head',
})

/**
* Multiple routes resolve to \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::index, so this export is a
* dictionary keyed by URI rather than a callable. Call a specific route with `index['<uri>'](...)`,
* or import the route by name from your generated `routes/` directory.
*/
export const index = {
    '/private/treasury/account_statements': indexf4f80d26af6ebca54287bf4b43953b44,
    '/private/treasury/properties/{property}/account_statements': indexf2a6352cbb10992f21b4eb6c463a68ba,
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:36
* @route '/private/treasury/properties/{property}/account_statements/create'
*/
export const create = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(args, options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '/private/treasury/properties/{property}/account_statements/create',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:36
* @route '/private/treasury/properties/{property}/account_statements/create'
*/
create.url = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { property: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { property: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            property: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        property: typeof args.property === 'object'
        ? args.property.id
        : args.property,
    }

    return create.definition.url
            .replace('{property}', parsedArgs.property.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:36
* @route '/private/treasury/properties/{property}/account_statements/create'
*/
create.get = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:36
* @route '/private/treasury/properties/{property}/account_statements/create'
*/
create.head = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(args, options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:86
* @route '/private/treasury/properties/{property}/account_statements'
*/
export const store = (args: { property: string | number } | [property: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/private/treasury/properties/{property}/account_statements',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:86
* @route '/private/treasury/properties/{property}/account_statements'
*/
store.url = (args: { property: string | number } | [property: string | number ] | string | number, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { property: args }
    }

    if (Array.isArray(args)) {
        args = {
            property: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        property: args.property,
    }

    return store.definition.url
            .replace('{property}', parsedArgs.property.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AccountStatementController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AccountStatementController.php:86
* @route '/private/treasury/properties/{property}/account_statements'
*/
store.post = (args: { property: string | number } | [property: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

const AccountStatementController = { index, create, store }

export default AccountStatementController