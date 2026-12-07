<?php

namespace App\Office\Enums\Treasury\PropertyTax;

use App\Office\Models\EntitySetting;
use App\Traits\HasEnumMaps;

enum PersuasiveInvoiceTemplate: string
{
    use HasEnumMaps;

    case BOXED = 'boxed';
    case CODED_HEADER = 'coded_header';
    case IPU_BILLING_SYSTEM = 'ipu_billing_system';

    protected static function maps(): array
    {
        return [
            'labels' => [
                self::BOXED->value => 'Encabezado clásico',
                self::CODED_HEADER->value => 'Encabezado con control documental',
                self::IPU_BILLING_SYSTEM->value => 'Sistema de facturación IPU (San Juan de Arama)',
            ],
            'content_partials' => [
                self::BOXED->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-content',
                self::CODED_HEADER->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-content',
                self::IPU_BILLING_SYSTEM->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-content-ipu',
            ],
            'header_partials' => [
                self::BOXED->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-header-boxed',
                self::CODED_HEADER->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-header-coded',
                self::IPU_BILLING_SYSTEM->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-header-ipu',
            ],
            'footer_partials' => [
                self::BOXED->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-footer-signature',
                self::CODED_HEADER->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-footer-signoff',
                self::IPU_BILLING_SYSTEM->value => 'pdf.treasury.property-tax.partials.persuasive-invoice-footer-ipu',
            ],
        ];
    }

    public function label(): string
    {
        return $this->map('labels');
    }

    /**
     * The Blade partial holding the document body. Variants that only swap
     * the header/footer share the default body; a variant with its own legal
     * text and liquidation table points at its own partial.
     */
    public function contentPartial(): string
    {
        return $this->map('content_partials');
    }

    /**
     * Extra stylesheet partial for the document <head>, for variants whose
     * page geometry differs from the shared persuasive invoice styles.
     */
    public function stylesPartial(): ?string
    {
        return match ($this) {
            self::IPU_BILLING_SYSTEM => 'pdf.treasury.property-tax.partials.persuasive-invoice-styles-ipu',
            default => null,
        };
    }

    /**
     * Partial with the fixed header/footer a variant repeats on every page.
     * dompdf only repeats fixed elements that are direct children of <body>,
     * so multi-invoice documents include it once at body level.
     */
    public function pageChromePartial(): ?string
    {
        return match ($this) {
            self::IPU_BILLING_SYSTEM => 'pdf.treasury.property-tax.partials.persuasive-invoice-page-chrome-ipu',
            default => null,
        };
    }

    /**
     * Whether the invoice carries debt older than its selected years as an
     * "Años anteriores" aggregate row. That row only makes sense when the
     * selected years are an unbroken run ending at the latest year with debt,
     * so templates without it (IPU) let staff pick non-consecutive years.
     */
    public function hasPriorYearsTotal(): bool
    {
        return match ($this) {
            self::IPU_BILLING_SYSTEM => false,
            default => true,
        };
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
        return self::tryFrom((string) EntitySetting::current()->persuasive_invoice_template) ?? self::BOXED;
    }
}
