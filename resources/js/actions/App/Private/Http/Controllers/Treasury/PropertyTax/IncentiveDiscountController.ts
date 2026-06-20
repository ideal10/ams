import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:18
* @route '/private/treasury/property_tax/settings/incentive_discounts'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/incentive_discounts',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:18
* @route '/private/treasury/property_tax/settings/incentive_discounts'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:18
* @route '/private/treasury/property_tax/settings/incentive_discounts'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:18
* @route '/private/treasury/property_tax/settings/incentive_discounts'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:32
* @route '/private/treasury/property_tax/settings/incentive_discounts/create'
*/
export const create = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/incentive_discounts/create',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:32
* @route '/private/treasury/property_tax/settings/incentive_discounts/create'
*/
create.url = (options?: RouteQueryOptions) => {
    return create.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:32
* @route '/private/treasury/property_tax/settings/incentive_discounts/create'
*/
create.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:32
* @route '/private/treasury/property_tax/settings/incentive_discounts/create'
*/
create.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:37
* @route '/private/treasury/property_tax/settings/incentive_discounts'
*/
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/private/treasury/property_tax/settings/incentive_discounts',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:37
* @route '/private/treasury/property_tax/settings/incentive_discounts'
*/
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:37
* @route '/private/treasury/property_tax/settings/incentive_discounts'
*/
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:52
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}/edit'
*/
export const edit = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

edit.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}/edit',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:52
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}/edit'
*/
edit.url = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { incentive_discount: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { incentive_discount: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            incentive_discount: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        incentive_discount: typeof args.incentive_discount === 'object'
        ? args.incentive_discount.id
        : args.incentive_discount,
    }

    return edit.definition.url
            .replace('{incentive_discount}', parsedArgs.incentive_discount.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:52
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}/edit'
*/
edit.get = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:52
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}/edit'
*/
edit.head = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: edit.url(args, options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:57
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}'
*/
export const update = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put","patch"],
    url: '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}',
} satisfies RouteDefinition<["put","patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:57
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}'
*/
update.url = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { incentive_discount: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { incentive_discount: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            incentive_discount: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        incentive_discount: typeof args.incentive_discount === 'object'
        ? args.incentive_discount.id
        : args.incentive_discount,
    }

    return update.definition.url
            .replace('{incentive_discount}', parsedArgs.incentive_discount.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:57
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}'
*/
update.put = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:57
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}'
*/
update.patch = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: update.url(args, options),
    method: 'patch',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:79
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}'
*/
export const destroy = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:79
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}'
*/
destroy.url = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { incentive_discount: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { incentive_discount: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            incentive_discount: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        incentive_discount: typeof args.incentive_discount === 'object'
        ? args.incentive_discount.id
        : args.incentive_discount,
    }

    return destroy.definition.url
            .replace('{incentive_discount}', parsedArgs.incentive_discount.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:79
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}'
*/
destroy.delete = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:72
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}/active_toggle'
*/
export const activeToggle = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

activeToggle.definition = {
    methods: ["patch"],
    url: '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}/active_toggle',
} satisfies RouteDefinition<["patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:72
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}/active_toggle'
*/
activeToggle.url = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { incentive_discount: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { incentive_discount: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            incentive_discount: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        incentive_discount: typeof args.incentive_discount === 'object'
        ? args.incentive_discount.id
        : args.incentive_discount,
    }

    return activeToggle.definition.url
            .replace('{incentive_discount}', parsedArgs.incentive_discount.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\IncentiveDiscountController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/IncentiveDiscountController.php:72
* @route '/private/treasury/property_tax/settings/incentive_discounts/{incentive_discount}/active_toggle'
*/
activeToggle.patch = (args: { incentive_discount: number | { id: number } } | [incentive_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

const IncentiveDiscountController = { index, create, store, edit, update, destroy, activeToggle }

export default IncentiveDiscountController