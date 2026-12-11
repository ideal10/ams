<?php

namespace App\Site\Support;

use App\Site\Models\Client;
use App\Site\Models\InterestLink;
use App\Site\Models\PrivacyPolicyVersion;
use App\Site\Models\ProductModule;
use App\Site\Models\Service;
use App\Site\Models\SupportPhone;
use Illuminate\Support\Facades\Storage;

/**
 * What the Admin's content currently does to the public site, for the
 * dashboard's "Estado del sitio público" card. Each check says whether things
 * look right (`ok`), what the visitor sees, and where to fix it.
 *
 * The thresholds mirror the Site pages: the home diagram
 * (App\Site\Support\IntegrationDiagram) and the 3-column services grid.
 * `route` is the Admin section where it is fixed.
 */
class SiteHealth
{
    /** @return list<array{ok: bool, title: string, detail: string, route: string}> */
    public static function checks(): array
    {
        return [
            static::whatsapp(),
            static::productModules(),
            static::services(),
            static::clientLogos(),
            static::inactiveLinks(),
            static::privacyPolicy(),
        ];
    }

    /**
     * The contact form asks to accept the data policy only once one is published.
     *
     * @return array{ok: bool, title: string, detail: string, route: string}
     */
    private static function privacyPolicy(): array
    {
        $current = PrivacyPolicyVersion::current();
        $withdrawn = $current ? null : PrivacyPolicyVersion::latest();

        return [
            'ok' => $current !== null,
            'title' => match (true) {
                $current !== null => __('Política de datos v:number publicada', ['number' => $current->number]),
                $withdrawn !== null => __('Política de datos v:number retirada', ['number' => $withdrawn->number]),
                default => __('Sin política de datos publicada'),
            },
            'detail' => $current
                ? __('El formulario de contacto pide aceptarla, como exige la Ley 1581 de 2012.')
                : __('El formulario de contacto está cerrado hasta que se publique una, como exige la Ley 1581 de 2012.'),
            'route' => 'admin.privacy-policy.index',
        ];
    }

    /** @return array{ok: bool, title: string, detail: string, route: string} */
    private static function whatsapp(): array
    {
        $phone = SupportPhone::primaryWhatsapp();

        return [
            'ok' => $phone !== null,
            'title' => $phone ? __('WhatsApp activo') : __('Sin WhatsApp activo'),
            'detail' => $phone
                ? __('Los botones de chat abren el :number.', ['number' => $phone->formattedNumber()])
                : __('No se muestran el botón flotante ni el de contacto del inicio.'),
            'route' => 'admin.support-phones.index',
        ];
    }

    /** @return array{ok: bool, title: string, detail: string, route: string} */
    private static function productModules(): array
    {
        $count = ProductModule::count();

        [$ok, $detail] = match (true) {
            $count < 3, $count > 16 => [false, __('El inicio muestra una lista en lugar del diagrama (funciona con 3 a 16).')],
            $count > 8 => [false, __('El diagrama del inicio muestra solo íconos; con 8 o menos se ven los nombres.')],
            default => [true, __('El diagrama del inicio se ve completo.')],
        };

        return [
            'ok' => $ok,
            'title' => trans_choice(':count componente|:count componentes', $count),
            'detail' => $detail,
            'route' => 'admin.product-modules.index',
        ];
    }

    /** @return array{ok: bool, title: string, detail: string, route: string} */
    private static function services(): array
    {
        $count = Service::count();
        $gap = $count > 0 && $count % 3 !== 0;

        return [
            'ok' => $count > 0 && ! $gap,
            'title' => trans_choice(':count servicio|:count servicios', $count),
            'detail' => match (true) {
                $count === 0 => __('La sección de servicios del inicio está vacía.'),
                $gap => __('La grilla de 3 columnas del inicio queda con un hueco en la última fila.'),
                default => __('La grilla del inicio queda completa.'),
            },
            'route' => 'admin.services.index',
        ];
    }

    /** @return array{ok: bool, title: string, detail: string, route: string} */
    private static function clientLogos(): array
    {
        $disk = Storage::disk('public');
        $missing = Client::query()->pluck('img')->filter(fn (?string $img): bool => ! $img || ! $disk->exists($img))->count();

        return [
            'ok' => $missing === 0,
            'title' => $missing === 0 ? __('Logos de clientes completos') : trans_choice(':count cliente sin logo|:count clientes sin logo', $missing),
            'detail' => $missing === 0
                ? __('Todos los clientes tienen su imagen.')
                : __('Su tarjeta sale sin imagen en el inicio y en ¿Quiénes somos?.'),
            'route' => 'admin.clients.index',
        ];
    }

    /** @return array{ok: bool, title: string, detail: string, route: string} */
    private static function inactiveLinks(): array
    {
        $count = InterestLink::query()->where('active', false)->count();

        return [
            'ok' => $count === 0,
            'title' => $count === 0 ? __('Enlaces de interés publicados') : trans_choice(':count enlace inactivo|:count enlaces inactivos', $count),
            'detail' => $count === 0
                ? __('Todos los enlaces se ven en la web.')
                : __('No se muestran en Enlaces de interés.'),
            'route' => 'admin.interest-links.index',
        ];
    }
}
