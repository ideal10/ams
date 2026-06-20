import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::show
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:41
* @route '/private/treasury/assessments/{assessment}'
*/
export const show = (args: { assessment: string | { id: string } } | [assessment: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

show.definition = {
    methods: ["get","head"],
    url: '/private/treasury/assessments/{assessment}',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::show
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:41
* @route '/private/treasury/assessments/{assessment}'
*/
show.url = (args: { assessment: string | { id: string } } | [assessment: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { assessment: args }
    }

    if (typeof args === 'object' && !Array.isArray(args) && 'id' in args) {
        args = { assessment: args.id }
    }

    if (Array.isArray(args)) {
        args = {
            assessment: args[0],
        }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
        assessment: typeof args.assessment === 'object'
        ? args.assessment.id
        : args.assessment,
    }

    return show.definition.url
            .replace('{assessment}', parsedArgs.assessment.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::show
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:41
* @route '/private/treasury/assessments/{assessment}'
*/
show.get = (args: { assessment: string | { id: string } } | [assessment: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::show
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:41
* @route '/private/treasury/assessments/{assessment}'
*/
show.head = (args: { assessment: string | { id: string } } | [assessment: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: show.url(args, options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:20
* @route '/private/treasury/properties/{property}/assessments'
*/
export const index = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(args, options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/private/treasury/properties/{property}/assessments',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:20
* @route '/private/treasury/properties/{property}/assessments'
*/
index.url = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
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

    return index.definition.url
            .replace('{property}', parsedArgs.property.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:20
* @route '/private/treasury/properties/{property}/assessments'
*/
index.get = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::index
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:20
* @route '/private/treasury/properties/{property}/assessments'
*/
index.head = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(args, options),
    method: 'head',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:34
* @route '/private/treasury/properties/{property}/assessments/create'
*/
export const create = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(args, options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '/private/treasury/properties/{property}/assessments/create',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:34
* @route '/private/treasury/properties/{property}/assessments/create'
*/
create.url = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions) => {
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

    return create.definition.url
            .replace('{property}', parsedArgs.property.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:34
* @route '/private/treasury/properties/{property}/assessments/create'
*/
create.get = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(args, options),
    method: 'get',
})

/**
* @see \App\Private\Http\Controllers\Treasury\PropertyTax\AssessmentController::create
* @see app/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController.php:34
* @route '/private/treasury/properties/{property}/assessments/create'
*/
create.head = (args: { property: string | { id: string } } | [property: string | { id: string } ] | string | { id: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(args, options),
    method: 'head',
})

const AssessmentController = { show, index, create }

export default AssessmentController