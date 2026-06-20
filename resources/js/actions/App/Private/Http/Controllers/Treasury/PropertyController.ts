import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::index
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:23
* @route '/private/treasury/properties'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/private/treasury/properties',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::index
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:23
* @route '/private/treasury/properties'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::index
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:23
* @route '/private/treasury/properties'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::index
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:23
* @route '/private/treasury/properties'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::show
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:47
* @route '/private/treasury/properties/{property}'
*/
export const show = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

show.definition = {
    methods: ["get","head"],
    url: '/private/treasury/properties/{property}',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::show
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:47
* @route '/private/treasury/properties/{property}'
*/
show.url = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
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

    return show.definition.url
            .replace('{property}', parsedArgs.property.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::show
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:47
* @route '/private/treasury/properties/{property}'
*/
show.get = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::show
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:47
* @route '/private/treasury/properties/{property}'
*/
show.head = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: show.url(args, options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::trashedToggle
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:94
* @route '/private/treasury/properties/{property}/trashed_toggle'
*/
export const trashedToggle = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: trashedToggle.url(args, options),
    method: 'patch',
})

trashedToggle.definition = {
    methods: ["patch"],
    url: '/private/treasury/properties/{property}/trashed_toggle',
} satisfies RouteDefinition<["patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::trashedToggle
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:94
* @route '/private/treasury/properties/{property}/trashed_toggle'
*/
trashedToggle.url = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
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

    return trashedToggle.definition.url
            .replace('{property}', parsedArgs.property.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::trashedToggle
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:94
* @route '/private/treasury/properties/{property}/trashed_toggle'
*/
trashedToggle.patch = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: trashedToggle.url(args, options),
    method: 'patch',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::mainOwnerToggle
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:105
* @route '/private/treasury/properties/owners/{property_owner}/main_toggle'
*/
export const mainOwnerToggle = (args: { property_owner: string | { id: string } } | [property_owner: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: mainOwnerToggle.url(args, options),
    method: 'patch',
})

mainOwnerToggle.definition = {
    methods: ["patch"],
    url: '/private/treasury/properties/owners/{property_owner}/main_toggle',
} satisfies RouteDefinition<["patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::mainOwnerToggle
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:105
* @route '/private/treasury/properties/owners/{property_owner}/main_toggle'
*/
mainOwnerToggle.url = (args: { property_owner: string | { id: string } } | [property_owner: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { property_owner: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { property_owner: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            property_owner: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        property_owner: typeof args.property_owner === 'object'
        ? args.property_owner.id
        : args.property_owner,
    }

    return mainOwnerToggle.definition.url
            .replace('{property_owner}', parsedArgs.property_owner.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyController::mainOwnerToggle
* @see app/Private/Http/Controllers/Treasury/PropertyController.php:105
* @route '/private/treasury/properties/owners/{property_owner}/main_toggle'
*/
mainOwnerToggle.patch = (args: { property_owner: string | { id: string } } | [property_owner: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: mainOwnerToggle.url(args, options),
    method: 'patch',
})

const PropertyController = { index, show, trashedToggle, mainOwnerToggle }

export default PropertyController