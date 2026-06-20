import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../../../../../wayfinder'
/**
* @see \App\Admin\Http\Controllers\Auth\AuthenticatedSessionController::create
* @see app/Admin/Http/Controllers/Auth/AuthenticatedSessionController.php:17
* @route '//localhost/admin/login'
*/
export const create = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '//localhost/admin/login',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Admin\Http\Controllers\Auth\AuthenticatedSessionController::create
* @see app/Admin/Http/Controllers/Auth/AuthenticatedSessionController.php:17
* @route '//localhost/admin/login'
*/
create.url = (options?: RouteQueryOptions) => {
    return create.definition.url + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\Auth\AuthenticatedSessionController::create
* @see app/Admin/Http/Controllers/Auth/AuthenticatedSessionController.php:17
* @route '//localhost/admin/login'
*/
create.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

/**
* @see \App\Admin\Http\Controllers\Auth\AuthenticatedSessionController::create
* @see app/Admin/Http/Controllers/Auth/AuthenticatedSessionController.php:17
* @route '//localhost/admin/login'
*/
create.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(options),
    method: 'head',
})

/**
* @see \App\Admin\Http\Controllers\Auth\AuthenticatedSessionController::store
* @see app/Admin/Http/Controllers/Auth/AuthenticatedSessionController.php:25
* @route '//localhost/admin/login'
*/
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '//localhost/admin/login',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Admin\Http\Controllers\Auth\AuthenticatedSessionController::store
* @see app/Admin/Http/Controllers/Auth/AuthenticatedSessionController.php:25
* @route '//localhost/admin/login'
*/
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\Auth\AuthenticatedSessionController::store
* @see app/Admin/Http/Controllers/Auth/AuthenticatedSessionController.php:25
* @route '//localhost/admin/login'
*/
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

/**
* @see \App\Admin\Http\Controllers\Auth\AuthenticatedSessionController::destroy
* @see app/Admin/Http/Controllers/Auth/AuthenticatedSessionController.php:53
* @route '//localhost/admin/logout'
*/
export const destroy = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: destroy.url(options),
    method: 'post',
})

destroy.definition = {
    methods: ["post"],
    url: '//localhost/admin/logout',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Admin\Http\Controllers\Auth\AuthenticatedSessionController::destroy
* @see app/Admin/Http/Controllers/Auth/AuthenticatedSessionController.php:53
* @route '//localhost/admin/logout'
*/
destroy.url = (options?: RouteQueryOptions) => {
    return destroy.definition.url + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\Auth\AuthenticatedSessionController::destroy
* @see app/Admin/Http/Controllers/Auth/AuthenticatedSessionController.php:53
* @route '//localhost/admin/logout'
*/
destroy.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: destroy.url(options),
    method: 'post',
})

const AuthenticatedSessionController = { create, store, destroy }

export default AuthenticatedSessionController