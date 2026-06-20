import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../../../../wayfinder'
/**
* @see \App\Admin\Http\Controllers\DashboardController::index
* @see app/Admin/Http/Controllers/DashboardController.php:11
* @route '//localhost/admin'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '//localhost/admin',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Admin\Http\Controllers\DashboardController::index
* @see app/Admin/Http/Controllers/DashboardController.php:11
* @route '//localhost/admin'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\DashboardController::index
* @see app/Admin/Http/Controllers/DashboardController.php:11
* @route '//localhost/admin'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Admin\Http\Controllers\DashboardController::index
* @see app/Admin/Http/Controllers/DashboardController.php:11
* @route '//localhost/admin'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

const DashboardController = { index }

export default DashboardController