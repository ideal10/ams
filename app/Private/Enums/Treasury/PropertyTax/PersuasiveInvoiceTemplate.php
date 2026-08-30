<?php

namespace App\Private\Enums\Treasury\PropertyTax;

use App\Traits\HasEnumMaps;

enum PersuasiveInvoiceTemplate: string
{
    use HasEnumMaps;

    case BOXED = 'boxed';
    case CODED_HEADER = 'coded_header';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::BOXED->value => 'Encabezado clásico',
                self::CODED_HEADER->value => 'Encabezado con control documental',
            ],
            'header_partials' => [
                self::BOXED->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-header-boxed',
                self::CODED_HEADER->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-header-coded',
            ],
            'footer_partials' => [
                self::BOXED->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-footer-signature',
                self::CODED_HEADER->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-footer-signoff',
            ],
        ];
    }

    public function label(): string
    {
        return $this->map('labels');
    }

    public function headerPartial(): string
    {
        return $this->map('header_partials');
    }

    public function footerPartial(): string
    {
        return $this->map('footer_partials');
    }

    public static function resolveForTenant(): self
    {
        return self::tryFrom((string) tenant('persuasive_invoice_template')) ?? self::BOXED;
    }
}
