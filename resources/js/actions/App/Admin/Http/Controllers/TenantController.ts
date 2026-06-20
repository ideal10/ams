import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../wayfinder'
/**
* @see \App\Admin\Http\Controllers\TenantController::index
* @see app/Admin/Http/Controllers/TenantController.php:18
* @route '//localhost/admin/tenants'
*/
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '//localhost/admin/tenants',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Admin\Http\Controllers\TenantController::index
* @see app/Admin/Http/Controllers/TenantController.php:18
* @route '//localhost/admin/tenants'
*/
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\TenantController::index
* @see app/Admin/Http/Controllers/TenantController.php:18
* @route '//localhost/admin/tenants'
*/
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

/**
* @see \App\Admin\Http\Controllers\TenantController::index
* @see app/Admin/Http/Controllers/TenantController.php:18
* @route '//localhost/admin/tenants'
*/
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Admin\Http\Controllers\TenantController::create
* @see app/Admin/Http/Controllers/TenantController.php:35
* @route '//localhost/admin/tenants/create'
*/
export const create = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '//localhost/admin/tenants/create',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Admin\Http\Controllers\TenantController::create
* @see app/Admin/Http/Controllers/TenantController.php:35
* @route '//localhost/admin/tenants/create'
*/
create.url = (options?: RouteQueryOptions) => {
    return create.definition.url + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\TenantController::create
* @see app/Admin/Http/Controllers/TenantController.php:35
* @route '//localhost/admin/tenants/create'
*/
create.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

/**
* @see \App\Admin\Http\Controllers\TenantController::create
* @see app/Admin/Http/Controllers/TenantController.php:35
* @route '//localhost/admin/tenants/create'
*/
create.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(options),
    method: 'head',
})

/**
* @see \App\Admin\Http\Controllers\TenantController::store
* @see app/Admin/Http/Controllers/TenantController.php:40
* @route '//localhost/admin/tenants'
*/
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '//localhost/admin/tenants',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Admin\Http\Controllers\TenantController::store
* @see app/Admin/Http/Controllers/TenantController.php:40
* @route '//localhost/admin/tenants'
*/
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\TenantController::store
* @see app/Admin/Http/Controllers/TenantController.php:40
* @route '//localhost/admin/tenants'
*/
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

/**
* @see \App\Admin\Http\Controllers\TenantController::show
* @see app/Admin/Http/Controllers/TenantController.php:0
* @route '//localhost/admin/tenants/{tenant}'
*/
export const show = (args: { tenant: string | number } | [tenant: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

show.definition = {
    methods: ["get","head"],
    url: '//localhost/admin/tenants/{tenant}',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Admin\Http\Controllers\TenantController::show
* @see app/Admin/Http/Controllers/TenantController.php:0
* @route '//localhost/admin/tenants/{tenant}'
*/
show.url = (args: { tenant: string | number } | [tenant: string | number ] | string | number, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { tenant: args }
    }

    if (Array.isArray(args)) {
        args = {
            tenant: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        tenant: args.tenant,
    }

    return show.definition.url
            .replace('{tenant}', parsedArgs.tenant.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\TenantController::show
* @see app/Admin/Http/Controllers/TenantController.php:0
* @route '//localhost/admin/tenants/{tenant}'
*/
show.get = (args: { tenant: string | number } | [tenant: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

/**
* @see \App\Admin\Http\Controllers\TenantController::show
* @see app/Admin/Http/Controllers/TenantController.php:0
* @route '//localhost/admin/tenants/{tenant}'
*/
show.head = (args: { tenant: string | number } | [tenant: string | number ] | string | number, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: show.url(args, options),
    method: 'head',
})

/**
* @see \App\Admin\Http\Controllers\TenantController::edit
* @see app/Admin/Http/Controllers/TenantController.php:67
* @route '//localhost/admin/tenants/{tenant}/edit'
*/
export const edit = (args: { tenant: string | { id: string } } | [tenant: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

edit.definition = {
    methods: ["get","head"],
    url: '//localhost/admin/tenants/{tenant}/edit',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Admin\Http\Controllers\TenantController::edit
* @see app/Admin/Http/Controllers/TenantController.php:67
* @route '//localhost/admin/tenants/{tenant}/edit'
*/
edit.url = (args: { tenant: string | { id: string } } | [tenant: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { tenant: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { tenant: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            tenant: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        tenant: typeof args.tenant === 'object'
        ? args.tenant.id
        : args.tenant,
    }

    return edit.definition.url
            .replace('{tenant}', parsedArgs.tenant.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\TenantController::edit
* @see app/Admin/Http/Controllers/TenantController.php:67
* @route '//localhost/admin/tenants/{tenant}/edit'
*/
edit.get = (args: { tenant: string | { id: string } } | [tenant: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: edit.url(args, options),
    method: 'get',
})

/**
* @see \App\Admin\Http\Controllers\TenantController::edit
* @see app/Admin/Http/Controllers/TenantController.php:67
* @route '//localhost/admin/tenants/{tenant}/edit'
*/
edit.head = (args: { tenant: string | { id: string } } | [tenant: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: edit.url(args, options),
    method: 'head',
})

/**
* @see \App\Admin\Http\Controllers\TenantController::update
* @see app/Admin/Http/Controllers/TenantController.php:80
* @route '//localhost/admin/tenants/{tenant}'
*/
export const update = (args: { tenant: string | { id: string } } | [tenant: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put","patch"],
    url: '//localhost/admin/tenants/{tenant}',
} satisfies RouteDefinition<["put","patch"]>

/**
* @see \App\Admin\Http\Controllers\TenantController::update
* @see app/Admin/Http/Controllers/TenantController.php:80
* @route '//localhost/admin/tenants/{tenant}'
*/
update.url = (args: { tenant: string | { id: string } } | [tenant: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { tenant: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { tenant: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            tenant: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        tenant: typeof args.tenant === 'object'
        ? args.tenant.id
        : args.tenant,
    }

    return update.definition.url
            .replace('{tenant}', parsedArgs.tenant.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\TenantController::update
* @see app/Admin/Http/Controllers/TenantController.php:80
* @route '//localhost/admin/tenants/{tenant}'
*/
update.put = (args: { tenant: string | { id: string } } | [tenant: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Admin\Http\Controllers\TenantController::update
* @see app/Admin/Http/Controllers/TenantController.php:80
* @route '//localhost/admin/tenants/{tenant}'
*/
update.patch = (args: { tenant: string | { id: string } } | [tenant: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'patch'> => ({
    url: update.url(args, options),
    method: 'patch',
})

/**
* @see \App\Admin\Http\Controllers\TenantController::destroy
* @see app/Admin/Http/Controllers/TenantController.php:105
* @route '//localhost/admin/tenants/{tenant}'
*/
export const destroy = (args: { tenant: string | { id: string } } | [tenant: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '//localhost/admin/tenants/{tenant}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Admin\Http\Controllers\TenantController::destroy
* @see app/Admin/Http/Controllers/TenantController.php:105
* @route '//localhost/admin/tenants/{tenant}'
*/
destroy.url = (args: { tenant: string | { id: string } } | [tenant: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { tenant: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { tenant: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            tenant: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        tenant: typeof args.tenant === 'object'
        ? args.tenant.id
        : args.tenant,
    }

    return destroy.definition.url
            .replace('{tenant}', parsedArgs.tenant.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Admin\Http\Controllers\TenantController::destroy
* @see app/Admin/Http/Controllers/TenantController.php:105
* @route '//localhost/admin/tenants/{tenant}'
*/
destroy.delete = (args: { tenant: string | { id: string } } | [tenant: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

const TenantController = { index, create, store, show, edit, update, destroy }

export default TenantController