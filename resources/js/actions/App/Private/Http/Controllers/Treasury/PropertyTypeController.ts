import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:18
* @route '/private/treasury/property_tax/settings/property_types'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/property_types',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:18
* @route '/private/treasury/property_tax/settings/property_types'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:18
* @route '/private/treasury/property_tax/settings/property_types'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:18
* @route '/private/treasury/property_tax/settings/property_types'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:25
* @route '/private/treasury/property_tax/settings/property_types/create'
*/
export const create = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/property_types/create',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:25
* @route '/private/treasury/property_tax/settings/property_types/create'
*/
create.url = (options?: RouteQueryOptions) => {
    return create.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:25
* @route '/private/treasury/property_tax/settings/property_types/create'
*/
create.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:25
* @route '/private/treasury/property_tax/settings/property_types/create'
*/
create.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:30
* @route '/private/treasury/property_tax/settings/property_types'
*/
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/private/treasury/property_tax/settings/property_types',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:30
* @route '/private/treasury/property_tax/settings/property_types'
*/
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:30
* @route '/private/treasury/property_tax/settings/property_types'
*/
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:42
* @route '/private/treasury/property_tax/settings/property_types/{property_type}/edit'
*/
export const edit = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

edit.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/property_types/{property_type}/edit',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:42
* @route '/private/treasury/property_tax/settings/property_types/{property_type}/edit'
*/
edit.url = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { property_type: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { property_type: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            property_type: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        property_type: typeof args.property_type === 'object'
        ? args.property_type.id
        : args.property_type,
    }

    return edit.definition.url
            .replace('{property_type}', parsedArgs.property_type.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:42
* @route '/private/treasury/property_tax/settings/property_types/{property_type}/edit'
*/
edit.get = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:42
* @route '/private/treasury/property_tax/settings/property_types/{property_type}/edit'
*/
edit.head = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: edit.url(args, options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:47
* @route '/private/treasury/property_tax/settings/property_types/{property_type}'
*/
export const update = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put","patch"],
    url: '/private/treasury/property_tax/settings/property_types/{property_type}',
} satisfies RouteDefinition<["put","patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:47
* @route '/private/treasury/property_tax/settings/property_types/{property_type}'
*/
update.url = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { property_type: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { property_type: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            property_type: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        property_type: typeof args.property_type === 'object'
        ? args.property_type.id
        : args.property_type,
    }

    return update.definition.url
            .replace('{property_type}', parsedArgs.property_type.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:47
* @route '/private/treasury/property_tax/settings/property_types/{property_type}'
*/
update.put = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:47
* @route '/private/treasury/property_tax/settings/property_types/{property_type}'
*/
update.patch = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: update.url(args, options),
    method: 'patch',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:66
* @route '/private/treasury/property_tax/settings/property_types/{property_type}'
*/
export const destroy = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/private/treasury/property_tax/settings/property_types/{property_type}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:66
* @route '/private/treasury/property_tax/settings/property_types/{property_type}'
*/
destroy.url = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { property_type: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { property_type: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            property_type: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        property_type: typeof args.property_type === 'object'
        ? args.property_type.id
        : args.property_type,
    }

    return destroy.definition.url
            .replace('{property_type}', parsedArgs.property_type.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:66
* @route '/private/treasury/property_tax/settings/property_types/{property_type}'
*/
destroy.delete = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:59
* @route '/private/treasury/property_tax/settings/property_types/{property_type}/active_toggle'
*/
export const activeToggle = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

activeToggle.definition = {
    methods: ["patch"],
    url: '/private/treasury/property_tax/settings/property_types/{property_type}/active_toggle',
} satisfies RouteDefinition<["patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:59
* @route '/private/treasury/property_tax/settings/property_types/{property_type}/active_toggle'
*/
activeToggle.url = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { property_type: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { property_type: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            property_type: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        property_type: typeof args.property_type === 'object'
        ? args.property_type.id
        : args.property_type,
    }

    return activeToggle.definition.url
            .replace('{property_type}', parsedArgs.property_type.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTypeController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTypeController.php:59
* @route '/private/treasury/property_tax/settings/property_types/{property_type}/active_toggle'
*/
activeToggle.patch = (args: { property_type: number | { id: number } } | [property_type: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

const PropertyTypeController = { index, create, store, edit, update, destroy, activeToggle }

export default PropertyTypeController