import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../wayfinder'
/**
* @see \App\Public\Http\Controllers\Page\ElectronicPaymentController::initiate
* @see app/Public/Http/Controllers/Page/ElectronicPaymentController.php:22
* @route '/predial/{property}/pagar'
*/
export const initiate = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: initiate.url(args, options),
    method: 'post',
})

initiate.definition = {
    methods: ["post"],
    url: '/predial/{property}/pagar',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Public\Http\Controllers\Page\ElectronicPaymentController::initiate
* @see app/Public/Http/Controllers/Page/ElectronicPaymentController.php:22
* @route '/predial/{property}/pagar'
*/
initiate.url = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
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

    return initiate.definition.url
            .replace('{property}', parsedArgs.property.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Public\Http\Controllers\Page\ElectronicPaymentController::initiate
* @see app/Public/Http/Controllers/Page/ElectronicPaymentController.php:22
* @route '/predial/{property}/pagar'
*/
initiate.post = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: initiate.url(args, options),
    method: 'post',
})

/**
* @see \App\Public\Http\Controllers\Page\ElectronicPaymentController::result
* @see app/Public/Http/Controllers/Page/ElectronicPaymentController.php:70
* @route '/predial/{property}/pago/{electronicPayment}'
*/
export const result = (args: { property: string | { id: string }, electronicPayment: string | { id: string } } | [property: string | { id: string }, electronicPayment: string | { id: string } ], options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: result.url(args, options),
    method: 'get',
})

result.definition = {
    methods: ["get","head"],
    url: '/predial/{property}/pago/{electronicPayment}',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Public\Http\Controllers\Page\ElectronicPaymentController::result
* @see app/Public/Http/Controllers/Page/ElectronicPaymentController.php:70
* @route '/predial/{property}/pago/{electronicPayment}'
*/
result.url = (args: { property: string | { id: string }, electronicPayment: string | { id: string } } | [property: string | { id: string }, electronicPayment: string | { id: string } ], options?: RouteQueryOptions) => {
    if (Array.isArray(args)) {
        args = {
            property: args[0],
            electronicPayment: args[1],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        property: typeof args.property === 'object'
        ? args.property.id
        : args.property,
        electronicPayment: typeof args.electronicPayment === 'object'
        ? args.electronicPayment.id
        : args.electronicPayment,
    }

    return result.definition.url
            .replace('{property}', parsedArgs.property.toString())
            .replace('{electronicPayment}', parsedArgs.electronicPayment.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Public\Http\Controllers\Page\ElectronicPaymentController::result
* @see app/Public/Http/Controllers/Page/ElectronicPaymentController.php:70
* @route '/predial/{property}/pago/{electronicPayment}'
*/
result.get = (args: { property: string | { id: string }, electronicPayment: string | { id: string } } | [property: string | { id: string }, electronicPayment: string | { id: string } ], options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: result.url(args, options),
    method: 'get',
})

/**
* @see \App\Public\Http\Controllers\Page\ElectronicPaymentController::result
* @see app/Public/Http/Controllers/Page/ElectronicPaymentController.php:70
* @route '/predial/{property}/pago/{electronicPayment}'
*/
result.head = (args: { property: string | { id: string }, electronicPayment: string | { id: string } } | [property: string | { id: string }, electronicPayment: string | { id: string } ], options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: result.url(args, options),
    method: 'head',
})

const ElectronicPaymentController = { initiate, result }

export default ElectronicPaymentController