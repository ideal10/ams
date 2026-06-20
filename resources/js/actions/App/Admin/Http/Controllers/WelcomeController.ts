import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../../../../wayfinder'
/**
* @see \App\Admin\Http\Controllers\WelcomeController::index
* @see app/Admin/Http/Controllers/WelcomeController.php:13
* @route '//localhost'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '//localhost',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Admin\Http\Controllers\WelcomeController::index
* @see app/Admin/Http/Controllers/WelcomeController.php:13
* @route '//localhost'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\WelcomeController::index
* @see app/Admin/Http/Controllers/WelcomeController.php:13
* @route '//localhost'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Admin\Http\Controllers\WelcomeController::index
* @see app/Admin/Http/Controllers/WelcomeController.php:13
* @route '//localhost'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

const WelcomeController = { index }

export default WelcomeController