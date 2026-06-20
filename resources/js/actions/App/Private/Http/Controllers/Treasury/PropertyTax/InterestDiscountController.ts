import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:18
* @route '/private/treasury/property_tax/settings/interest_discounts'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/interest_discounts',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:18
* @route '/private/treasury/property_tax/settings/interest_discounts'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:18
* @route '/private/treasury/property_tax/settings/interest_discounts'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:18
* @route '/private/treasury/property_tax/settings/interest_discounts'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:32
* @route '/private/treasury/property_tax/settings/interest_discounts/create'
*/
export const create = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/interest_discounts/create',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:32
* @route '/private/treasury/property_tax/settings/interest_discounts/create'
*/
create.url = (options?: RouteQueryOptions) => {
    return create.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:32
* @route '/private/treasury/property_tax/settings/interest_discounts/create'
*/
create.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:32
* @route '/private/treasury/property_tax/settings/interest_discounts/create'
*/
create.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:37
* @route '/private/treasury/property_tax/settings/interest_discounts'
*/
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/private/treasury/property_tax/settings/interest_discounts',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:37
* @route '/private/treasury/property_tax/settings/interest_discounts'
*/
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::store
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:37
* @route '/private/treasury/property_tax/settings/interest_discounts'
*/
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:50
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}/edit'
*/
export const edit = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

edit.definition = {
    methods: ["get","head"],
    url: '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}/edit',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:50
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}/edit'
*/
edit.url = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { interest_discount: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { interest_discount: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            interest_discount: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        interest_discount: typeof args.interest_discount === 'object'
        ? args.interest_discount.id
        : args.interest_discount,
    }

    return edit.definition.url
            .replace('{interest_discount}', parsedArgs.interest_discount.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:50
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}/edit'
*/
edit.get = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::edit
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:50
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}/edit'
*/
edit.head = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: edit.url(args, options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:55
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}'
*/
export const update = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put","patch"],
    url: '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}',
} satisfies RouteDefinition<["put","patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:55
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}'
*/
update.url = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { interest_discount: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { interest_discount: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            interest_discount: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        interest_discount: typeof args.interest_discount === 'object'
        ? args.interest_discount.id
        : args.interest_discount,
    }

    return update.definition.url
            .replace('{interest_discount}', parsedArgs.interest_discount.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:55
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}'
*/
update.put = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::update
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:55
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}'
*/
update.patch = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: update.url(args, options),
    method: 'patch',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:75
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}'
*/
export const destroy = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:75
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}'
*/
destroy.url = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { interest_discount: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { interest_discount: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            interest_discount: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        interest_discount: typeof args.interest_discount === 'object'
        ? args.interest_discount.id
        : args.interest_discount,
    }

    return destroy.definition.url
            .replace('{interest_discount}', parsedArgs.interest_discount.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::destroy
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:75
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}'
*/
destroy.delete = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:68
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}/active_toggle'
*/
export const activeToggle = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

activeToggle.definition = {
    methods: ["patch"],
    url: '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}/active_toggle',
} satisfies RouteDefinition<["patch"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:68
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}/active_toggle'
*/
activeToggle.url = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { interest_discount: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { interest_discount: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            interest_discount: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        interest_discount: typeof args.interest_discount === 'object'
        ? args.interest_discount.id
        : args.interest_discount,
    }

    return activeToggle.definition.url
            .replace('{interest_discount}', parsedArgs.interest_discount.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\InterestDiscountController::activeToggle
* @see app/Private/Http/Controllers/Treasury/PropertyTax/InterestDiscountController.php:68
* @route '/private/treasury/property_tax/settings/interest_discounts/{interest_discount}/active_toggle'
*/
activeToggle.patch = (args: { interest_discount: number | { id: number } } | [interest_discount: number | { id: number } ] | number | { id: number }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: activeToggle.url(args, options),
    method: 'patch',
})

const InterestDiscountController = { index, create, store, edit, update, destroy, activeToggle }

export default InterestDiscountController