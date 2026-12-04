<?php

namespace App\Services\Pdf;

use App\Models\Tenant;

/**
 * The entity that issues a PDF document: the name, NIT, entity and contact
 * details that the document header and footer print. Mirrors financiero's
 * App\Pdf\Issuer, reading the current tenant instead of `configbasica`.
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

        return $tenant ? self::fromTenant($tenant) : new self('', '');
    }

    public static function fromTenant(Tenant $tenant): self
    {
        $text = fn (string $attribute): string => trim((string) ($tenant->{$attribute} ?? ''));

        return new self(
            $text('name'),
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
