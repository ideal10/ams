import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../../../../../wayfinder'
/**
* @see \App\Private\Http\Controllers\Api\ElectronicPaymentWebhookController::__invoke
* @see app/Private/Http/Controllers/Api/ElectronicPaymentWebhookController.php:15
* @route '/private/api/v1/electronic-payments/webhook'
*/
const ElectronicPaymentWebhookController = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: ElectronicPaymentWebhookController.url(options),
    method: 'post',
})

ElectronicPaymentWebhookController.definition = {
    methods: ["post"],
    url: '/private/api/v1/electronic-payments/webhook',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Private\Http\Controllers\Api\ElectronicPaymentWebhookController::__invoke
* @see app/Private/Http/Controllers/Api/ElectronicPaymentWebhookController.php:15
* @route '/private/api/v1/electronic-payments/webhook'
*/
ElectronicPaymentWebhookController.url = (options?: RouteQueryOptions) => {
    return ElectronicPaymentWebhookController.definition.url + queryParams(options)
}

/**
* @see \App\Private\Http\Controllers\Api\ElectronicPaymentWebhookController::__invoke
* @see app/Private/Http/Controllers/Api/ElectronicPaymentWebhookController.php:15
* @route '/private/api/v1/electronic-payments/webhook'
*/
ElectronicPaymentWebhookController.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: ElectronicPaymentWebhookController.url(options),
    method: 'post',
})

export default ElectronicPaymentWebhookController