import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:18
* @route '/private/treasury/property_tax/settings/statutes'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/statutes',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:18
* @route '/private/treasury/property_tax/settings/statutes'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:18
* @route '/private/treasury/property_tax/settings/statutes'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:18
* @route '/private/treasury/property_tax/settings/statutes'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:31
* @route '/private/treasury/property_tax/settings/statutes/create'
*/
export const create = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/statutes/create',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:31
* @route '/private/treasury/property_tax/settings/statutes/create'
*/
create.url = (options?: RouteQueryOptions) => {
    return create.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:31
* @route '/private/treasury/property_tax/settings/statutes/create'
*/
create.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:31
* @route '/private/treasury/property_tax/settings/statutes/create'
*/
create.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:36
* @route '/private/treasury/property_tax/settings/statutes'
*/
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/private/treasury/property_tax/settings/statutes',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:36
* @route '/private/treasury/property_tax/settings/statutes'
*/
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:36
* @route '/private/treasury/property_tax/settings/statutes'
*/
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:55
* @route '/private/treasury/property_tax/settings/statutes/{statute}/edit'
*/
export const edit = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

edit.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/statutes/{statute}/edit',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:55
* @route '/private/treasury/property_tax/settings/statutes/{statute}/edit'
*/
edit.url = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { statute: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { statute: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            statute: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        statute: typeof args.statute === 'object'
        ? args.statute.id
        : args.statute,
    }

    return edit.definition.url
            .replace('{statute}', parsedArgs.statute.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:55
* @route '/private/treasury/property_tax/settings/statutes/{statute}/edit'
*/
edit.get = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:55
* @route '/private/treasury/property_tax/settings/statutes/{statute}/edit'
*/
edit.head = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: edit.url(args, options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:60
* @route '/private/treasury/property_tax/settings/statutes/{statute}'
*/
export const update = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put","patch"],
    url: '/private/treasury/property_tax/settings/statutes/{statute}',
} satisfies RouteDefinition<["put","patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:60
* @route '/private/treasury/property_tax/settings/statutes/{statute}'
*/
update.url = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { statute: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { statute: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            statute: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        statute: typeof args.statute === 'object'
        ? args.statute.id
        : args.statute,
    }

    return update.definition.url
            .replace('{statute}', parsedArgs.statute.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:60
* @route '/private/treasury/property_tax/settings/statutes/{statute}'
*/
update.put = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:60
* @route '/private/treasury/property_tax/settings/statutes/{statute}'
*/
update.patch = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: update.url(args, options),
    method: 'patch',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:86
* @route '/private/treasury/property_tax/settings/statutes/{statute}'
*/
export const destroy = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/private/treasury/property_tax/settings/statutes/{statute}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:86
* @route '/private/treasury/property_tax/settings/statutes/{statute}'
*/
destroy.url = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { statute: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { statute: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            statute: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        statute: typeof args.statute === 'object'
        ? args.statute.id
        : args.statute,
    }

    return destroy.definition.url
            .replace('{statute}', parsedArgs.statute.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:86
* @route '/private/treasury/property_tax/settings/statutes/{statute}'
*/
destroy.delete = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:79
* @route '/private/treasury/property_tax/settings/statutes/{statute}/active_toggle'
*/
export const activeToggle = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

activeToggle.definition = {
    methods: ["patch"],
    url: '/private/treasury/property_tax/settings/statutes/{statute}/active_toggle',
} satisfies RouteDefinition<["patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:79
* @route '/private/treasury/property_tax/settings/statutes/{statute}/active_toggle'
*/
activeToggle.url = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { statute: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { statute: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            statute: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        statute: typeof args.statute === 'object'
        ? args.statute.id
        : args.statute,
    }

    return activeToggle.definition.url
            .replace('{statute}', parsedArgs.statute.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\StatuteController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/StatuteController.php:79
* @route '/private/treasury/property_tax/settings/statutes/{statute}/active_toggle'
*/
activeToggle.patch = (args: { statute: number | { id: number } } | [statute: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

const StatuteController = { index, create, store, edit, update, destroy, activeToggle }

export default StatuteController