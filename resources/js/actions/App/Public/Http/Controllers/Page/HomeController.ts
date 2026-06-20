import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../../../../../wayfinder'
/**
* @see \App\Public\Http\Controllers\Page\HomeController::index
* @see app/Public/Http/Controllers/Page/HomeController.php:11
* @route '/'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Public\Http\Controllers\Page\HomeController::index
* @see app/Public/Http/Controllers/Page/HomeController.php:11
* @route '/'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Public\Http\Controllers\Page\HomeController::index
* @see app/Public/Http/Controllers/Page/HomeController.php:11
* @route '/'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Public\Http\Controllers\Page\HomeController::index
* @see app/Public/Http/Controllers/Page/HomeController.php:11
* @route '/'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

const HomeController = { index }

export default HomeController