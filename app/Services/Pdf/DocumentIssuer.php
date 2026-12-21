<?php

namespace App\Services\Pdf;

use App\Office\Models\EntitySetting;

/**
 * The entity that issues a PDF document: the name, NIT, entity and contact
 * details that the document header and footer print. Mirrors financiero's
 * App\Pdf\Issuer, reading the tenant's name and its entity settings
 * (EntitySetting::current(), so the tenant-settings flag picks the copy)
 * instead of `configbasica`.
 */
final readonly class DocumentIssuer
{
    public function __construct(
        public string $name,
        public string $taxId,
        public string $entity = '',
        public string $address = '',
        public string $phone = '',
        public string $email = '',
        public string $website = '',
    ) {}

    public static function current(): self
    {
        $tenant = tenant();

        return $tenant ? self::fromSettings((string) $tenant->name, EntitySetting::current()) : new self('', '');
    }

    public static function fromSettings(string $name, EntitySetting $settings): self
    {
        $text = fn (string $attribute): string => trim((string) ($settings->{$attribute} ?? ''));

        return new self(
            trim($name),
            $text('identification_number'),
            $text('entity'),
            $text('address'),
            $text('phone_number'),
            $text('email'),
            $text('website'),
        );
    }

    /**
     * The non-empty contact details, labelled for the document footer.
     *
     * @return list<string>
     */
    public function contactLines(): array
    {
        $labelled = [
            'Dirección' => $this->address,
            'Teléfono' => $this->phone,
            'Email' => $this->email,
            'Página web' => $this->website,
        ];

        $lines = [];

        foreach ($labelled as $label => $value) {
            if ($value !== '') {
                $lines[] = "{$label}: {$value}";
            }
        }

        return $lines;
    }
}
