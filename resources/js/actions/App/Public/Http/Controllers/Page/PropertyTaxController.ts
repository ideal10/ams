import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../wayfinder'
/**
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::index
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:24
* @route '/predial'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/predial',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::index
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:24
* @route '/predial'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::index
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:24
* @route '/predial'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::index
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:24
* @route '/predial'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::search
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:0
* @route '/predial/buscar'
*/
export const search = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: search.url(options),
    method: 'get',
})

search.definition = {
    methods: ["get","head"],
    url: '/predial/buscar',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::search
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:0
* @route '/predial/buscar'
*/
search.url = (options?: RouteQueryOptions) => {
    return search.definition.url + queryParams(options)
}

/**
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::search
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:0
* @route '/predial/buscar'
*/
search.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: search.url(options),
    method: 'get',
})

/**
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::search
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:0
* @route '/predial/buscar'
*/
search.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: search.url(options),
    method: 'head',
})

/**
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::show
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:38
* @route '/predial/{property}'
*/
export const show = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

show.definition = {
    methods: ["get","head"],
    url: '/predial/{property}',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::show
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:38
* @route '/predial/{property}'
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
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::show
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:38
* @route '/predial/{property}'
*/
show.get = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

/**
* @see \App\Public\Http\Controllers\Page\PropertyTaxController::show
* @see app/Public/Http/Controllers/Page/PropertyTaxController.php:38
* @route '/predial/{property}'
*/
show.head = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: show.url(args, options),
    method: 'head',
})

const PropertyTaxController = { index, search, show }

export default PropertyTaxController